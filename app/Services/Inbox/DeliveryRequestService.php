<?php

namespace App\Services\Inbox;

use App\Http\Controllers\InboxController;
use App\Jobs\SendInboxPush;
use App\Models\Customer;
use App\Models\DeliveryRequest;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\OrderNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One-time public link on which a customer types delivery details; the result is a draft order, never a confirmed one. */
class DeliveryRequestService
{
    /** Returns the public URL. The token is shown once; only its sha256 is stored. */
    public function issue(InboxConversation $conversation, User $by): string
    {
        $token = Str::random(48);
        DeliveryRequest::create([
            'conversation_id' => $conversation->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(72),
            'created_by' => $by->id,
        ]);

        return url('/d/'.$token);
    }

    /** The delivery form's fields, for the web page and the customer app. */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['bail', 'required', 'string', 'max:40', fn ($a, $v, $fail) => InboxController::canonicalPhone((string) $v) !== null ?: $fail(__('Enter a phone number with 10 to 15 digits.'))],
            'address' => ['required', 'string', 'max:500'],
            'thana' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ];
    }

    /** @throws DeliveryRequestException */
    public function check(string $token): void
    {
        $request = $this->lookup($token);
        if (! $request) {
            throw new DeliveryRequestException;
        }
    }

    /** @throws DeliveryRequestException */
    public function submit(string $token, array $data): OrderNote
    {
        $hash = hash('sha256', $token);
        $canonical = InboxController::canonicalPhone((string) $data['phone']);

        [$note, $message] = DB::transaction(function () use ($hash, $data, $canonical) {
            // The lock plus the re-check means two concurrent submits cannot both create a draft.
            $request = DeliveryRequest::where('token_hash', $hash)->lockForUpdate()->first();
            if (! $request || ! hash_equals($request->token_hash, $hash) || $request->used_at || $request->expires_at->isPast()) {
                throw new DeliveryRequestException;
            }

            $conversation = InboxConversation::lockForUpdate()->findOrFail($request->conversation_id);
            $phone = Customer::localPhone($canonical);
            $customer = Customer::matchingPhone($phone) ?? Customer::create(['name' => $data['name'], 'phone' => $phone]);

            $note = OrderNote::create([
                'customer_id' => $customer->id,
                'conversation_id' => $conversation->id,
                'is_draft' => true,
                'name' => $data['name'],
                'phone' => $phone,
                'address' => $data['address'],
                'thana' => $data['thana'],
                'district' => $data['district'],
                'paid' => 0, 'due' => 0, 'total' => 0,
                'product_list' => '',
            ]);

            $conversation->customer_id ??= $customer->id;
            if (! empty($data['marketing_opt_in']) && ! $conversation->marketing_opt_in_at) {
                $conversation->marketing_opt_in_at = now();
                $conversation->marketing_opt_in_source = 'delivery_form';
            }
            // last_inbound_at is left alone: a form is not a chat message and must not reopen the reply window.
            $conversation->last_message_at = $conversation->last_message_at?->max(now()) ?? now();
            $conversation->unread_count++;
            $conversation->save();

            $message = InboxMessage::create([
                'conversation_id' => $conversation->id,
                'external_id' => 'delivery-form:'.$request->id,
                'direction' => 'in', 'type' => 'text', 'status' => 'received', 'sent_at' => now(),
                'body' => "Delivery details received — draft order #{$note->id}",
            ]);
            $request->update(['used_at' => now()]);

            return [$note, $message];
        });

        SendInboxPush::dispatch($message->id);

        return $note;
    }

    private function lookup(string $token): ?DeliveryRequest
    {
        $hash = hash('sha256', $token);
        $request = DeliveryRequest::where('token_hash', $hash)->first();

        return $request && hash_equals($request->token_hash, $hash) && ! $request->used_at && ! $request->expires_at->isPast() ? $request : null;
    }
}

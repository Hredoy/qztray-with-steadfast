<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\PushToken;
use App\Services\Inbox\ChannelException;
use App\Services\Inbox\Channels\ChannelRegistry;
use App\Services\Inbox\Channels\WhatsAppChannel;
use App\Services\Inbox\DeliveryRequestService;
use App\Services\Inbox\WhatsAppCloud;
use App\Services\Inbox\WhatsAppException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** JSON behind both inboxes: the web page and the mobile app. */
class InboxController extends Controller
{
    public function __construct(private WhatsAppCloud $whatsApp, private ChannelRegistry $channels) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search'));

        $page = InboxConversation::query()
            ->with(['customer', 'latestMessage'])
            ->when($request->boolean('unread'), fn ($q) => $q->where('unread_count', '>', 0))
            ->when(in_array($request->query('channel'), ['whatsapp', 'messenger', 'instagram'], true), fn ($q) => $q->where('channel', $request->query('channel')))
            ->when($request->query('lead_status'), fn ($q, $status) => $q->where('lead_status', $status))
            ->when($request->query('followup') === 'due', fn ($q) => $q->whereDate('followup_at', '<=', today(InboxConversation::FOLLOWUP_TIMEZONE)->toDateString()))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")))
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(30)
            ->through(fn ($c) => $this->conversation($c));

        return response()->json($page);
    }

    public function show(Request $request, InboxConversation $conversation): JsonResponse
    {
        // By the time sent, not stored: Meta redelivers late and out of order.
        $before = $request->integer('before') ? $conversation->messages()->find($request->integer('before')) : null;
        $messages = $conversation->messages()
            ->when($before, fn ($q) => $q->where(fn ($q) => $q->where('sent_at', '<', $before->sent_at)
                ->orWhere(fn ($q) => $q->where('sent_at', $before->sent_at)->where('id', '<', $before->id))))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(50)->get()->reverse()->values();

        if ($conversation->unread_count) {
            $conversation->update(['unread_count' => 0]);
        }

        return response()->json([
            'conversation' => $this->conversation($conversation),
            'messages' => $messages->map(fn ($m) => $this->message($m)),
        ]);
    }

    public function store(Request $request, InboxConversation $conversation): JsonResponse
    {
        $file = $request->file('file');
        $isImage = $file && in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'], true);
        $data = $request->validate([
            'text' => ['required_without:file', 'nullable', 'string', 'max:4096'],
            'file' => $isImage ? ['file', 'mimes:jpg,jpeg,png', 'dimensions:max_width=8000,max_height=8000', 'max:5120'] : ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,txt', 'max:16384'],
        ]);
        abort_unless($conversation->windowOpen(), 422, $this->windowClosedText($conversation));

        $message = $this->outgoing($request, $conversation, [
            'type' => $file ? ($isImage ? 'image' : 'document') : 'text',
            'body' => $data['text'] ?? null,
            'media_mime' => $file?->getMimeType(),
            'media_name' => $file ? Str::limit($file->getClientOriginalName(), 200, '') : null,
        ]);
        if ($file) {
            $path = $file->storeAs('inbox-out', (string) $message->id, ['disk' => 'local', 'directory_visibility' => 'public']);
            abort_unless($path, 500, 'Could not save the file.');
            $message->update(['media_path' => $path]);
        }

        return response()->json(['message' => $this->message($this->deliver($message))], 201);
    }

    public function template(Request $request, InboxConversation $conversation): JsonResponse
    {
        abort_unless($conversation->channel === 'whatsapp', 422, 'Templates are only for WhatsApp chats.');
        $data = $request->validate(['name' => ['required', 'string'], 'language' => ['required', 'string', 'max:20']]);
        $template = collect($this->approvedTemplates())->first(fn ($t) => $t['name'] === $data['name'] && $t['language'] === $data['language']);
        abort_unless($template, 422, 'That template is not available.');

        $message = $this->outgoing($request, $conversation, [
            'type' => 'template',
            'body' => $template['body'],
            'template_name' => $template['name'],
            'template_language' => $template['language'],
        ]);

        return response()->json(['message' => $this->message($this->deliver($message))], 201);
    }

    public function templates(): JsonResponse
    {
        return response()->json(['data' => $this->approvedTemplates()]);
    }

    /** Sends a one-time delivery-details link as a normal reply; the window check and failure handling are the ones store() uses. */
    public function deliveryForm(Request $request, InboxConversation $conversation, DeliveryRequestService $requests): JsonResponse
    {
        abort_unless($conversation->windowOpen(), 422, $this->windowClosedText($conversation));

        $url = $requests->issue($conversation, $request->user());
        // A failed send keeps the link in the message body so Retry resends a live link (it expires in 72h).
        $message = $this->deliver($this->outgoing($request, $conversation, ['type' => 'text', 'body' => 'Please fill your delivery details here: '.$url]));

        return response()->json(['message' => $this->message($message)], 201);
    }

    public function retry(InboxMessage $message): JsonResponse
    {
        abort_if($message->type === 'template' && $message->conversation->channel !== 'whatsapp', 422, 'Templates are only for WhatsApp chats.');
        abort_unless($message->type === 'template' || $message->conversation->windowOpen(), 422, $this->windowClosedText($message->conversation));

        // Claim atomically so a double tap sends once.
        $claimed = InboxMessage::whereKey($message->id)->where('direction', 'out')->where('status', 'failed')->update(['status' => 'sending', 'error' => null]);
        abort_unless($claimed, 422, 'Only a failed message can be sent again.');

        return response()->json(['message' => $this->message($this->deliver($message->fresh()))]);
    }

    public function lead(Request $request, InboxConversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'lead_status' => ['present', 'nullable', Rule::in(InboxConversation::LEAD_STATUSES)],
            'lead_note' => ['nullable', 'string', 'max:2000'],
            // Absent key leaves the date alone so older clients keep working.
            'followup_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $conversation->update($data);

        return response()->json(['conversation' => $this->conversation($conversation)]);
    }

    /** Records consent only. Nothing in the app sends marketing. */
    public function marketing(Request $request, InboxConversation $conversation): JsonResponse
    {
        $data = $request->validate(['opt_in' => ['required', 'boolean']]);

        if (! $data['opt_in']) {
            $conversation->update(['marketing_opt_in_at' => null, 'marketing_opt_in_source' => null]);
        } elseif (! $conversation->marketing_opt_in_at) {
            // Keep an earlier record (for example the delivery form) as it is.
            $conversation->update(['marketing_opt_in_at' => now(), 'marketing_opt_in_source' => 'staff']);
        }

        return response()->json(['conversation' => $this->conversation($conversation)]);
    }

    public function customer(Request $request, InboxConversation $conversation): JsonResponse
    {
        // Messenger and Instagram chats carry no number: staff type it in.
        $needsPhone = $conversation->channel !== 'whatsapp' && ! $conversation->phone;
        $data = $request->validate([
            'name' => [$needsPhone ? 'required' : 'nullable', 'string', 'max:255'],
            'phone' => $needsPhone ? ['required', 'string', 'max:40', fn ($a, $v, $fail) => $this->canonicalPhone((string) $v) !== null ?: $fail('Enter a phone number with 10 to 15 digits.')] : ['sometimes'],
        ]);

        if (! $conversation->customer_id) {
            if ($needsPhone) {
                $conversation->phone = $this->canonicalPhone($data['phone']);
                $phone = Customer::localPhone($conversation->phone);
            } else {
                $phone = Customer::localPhone($conversation->external_id);
            }
            $customer = Customer::matchingPhone($phone)
                ?? Customer::create(['name' => ($data['name'] ?? null) ?: ($conversation->name ?: $phone), 'phone' => $phone]);
            $conversation->customer_id = $customer->id;
            $conversation->save();
        }

        return response()->json(['conversation' => $this->conversation($conversation->load('customer'))]);
    }

    /** Digits starting 880 (01712345678, +880 1712-345678 and 8801712345678 all give 8801712345678); null unless the typed number has 10-15 digits. */
    public static function canonicalPhone(string $input): ?string
    {
        $digits = preg_replace('/[\s\-()+]/', '', $input);

        return preg_match('/^\d{10,15}$/', $digits) ? preg_replace('/^0(?!0)/', '880', $digits) : null;
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:191', 'regex:/^Expo(nent)?PushToken\[[^\]]+\]$/']]);
        PushToken::updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'api_token_id' => $request->attributes->get('apiToken')->id],
        );

        return response()->json(['message' => 'Saved.']);
    }

    public function media(InboxMessage $message)
    {
        $disk = Storage::disk('local');
        abort_unless($message->media_path && $disk->exists($message->media_path), 404);

        // Customers choose these files: only types a browser cannot run script from are shown in place.
        $mime = (string) $message->media_mime;
        $inline = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)
            || str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/');

        return $disk->response(
            $message->media_path,
            str_replace(['/', '\\', '%'], '-', $message->media_name ?: 'file-'.$message->id),
            ['Content-Type' => $inline ? $mime : 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'],
            $inline ? 'inline' : 'attachment',
        );
    }

    private function windowClosedText(InboxConversation $conversation): string
    {
        $channel = $this->channels->find($conversation->channel);
        if ($channel && ! $channel->supportsTemplates()) {
            return "The {$channel->windowHours()}-hour reply window has closed. The customer must message first.";
        }

        return 'More than 24 hours since the customer wrote. Send a template instead.';
    }

    private function approvedTemplates(): array
    {
        try {
            return $this->whatsApp->templates();
        } catch (WhatsAppException $e) {
            abort(422, $e->getMessage());
        }
    }

    private function outgoing(Request $request, InboxConversation $conversation, array $attributes): InboxMessage
    {
        $message = $conversation->messages()->create($attributes + [
            'direction' => 'out', 'status' => 'sending', 'sent_by' => $request->user()->id, 'sent_at' => now(),
        ]);
        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    /** The row exists as "sending" before Meta is called, so nothing is lost or shown as sent when it was not. */
    private function deliver(InboxMessage $message): InboxMessage
    {
        $conversation = $message->conversation;

        try {
            $channel = $this->channels->for($conversation->channel);
            $id = match ($message->type) {
                'text' => $channel->sendText($conversation, $message->body),
                'template' => $channel instanceof WhatsAppChannel
                    ? $channel->sendTemplate($conversation->external_id, $message->template_name, $message->template_language)
                    : throw new ChannelException('Templates are only for WhatsApp chats.'),
                default => $channel->sendMedia($conversation, $message->type, Storage::disk('local')->path($message->media_path), $message->media_mime, $message->media_name, $message->body),
            };
            $message->update(['external_id' => $id, 'status' => 'sent']);
        } catch (\Throwable $e) {
            if (! $e instanceof ChannelException) {
                report($e);
            }
            $message->update(['status' => 'failed', 'error' => mb_substr($e instanceof ChannelException ? $e->getMessage() : 'Could not send.', 0, 500)]);
        }

        return $message;
    }

    private function conversation(InboxConversation $c): array
    {
        $last = $c->latestMessage;

        return [
            'id' => $c->id,
            'channel' => $c->channel,
            'supports_templates' => (bool) $this->channels->find($c->channel)?->supportsTemplates(),
            'name' => $c->name,
            'phone' => $c->phone,
            'unread_count' => $c->unread_count,
            'last_message_at' => $c->last_message_at?->toISOString(),
            'window_open' => $c->windowOpen(),
            'lead_status' => $c->lead_status,
            'lead_note' => $c->lead_note,
            'followup_at' => $c->followup_at?->toDateString(),
            'marketing_opt_in' => $c->marketing_opt_in_at !== null,
            'marketing_opt_in_source' => $c->marketing_opt_in_source,
            'customer' => $c->customer ? ['id' => $c->customer->id, 'name' => $c->customer->name] : null,
            'preview' => $last ? Str::limit($last->body ?? '['.$last->type.']', 80) : '',
        ];
    }

    private function message(InboxMessage $m): array
    {
        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'type' => $m->type,
            'body' => $m->body,
            'status' => $m->status,
            'error' => $m->error,
            'has_media' => (bool) $m->media_path,
            'media_name' => $m->media_name,
            'sent_at' => $m->sent_at?->toISOString(),
        ];
    }
}

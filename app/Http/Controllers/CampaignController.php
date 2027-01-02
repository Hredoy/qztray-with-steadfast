<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CustomerGroup;
use App\Models\PushToken;
use App\Services\Customers\CustomerSegments;
use App\Services\Push\Campaigns;
use App\Services\Push\Fcm;
use App\Support\Images;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CampaignController extends Controller
{
    public function index(Fcm $fcm)
    {
        return Inertia::render('campaigns/Index', [
            'campaigns' => Campaign::withCount([
                'sends as sent' => fn ($q) => $q->where('ok', true),
                'sends as failed' => fn ($q) => $q->where('ok', false),
                'sends as opened' => fn ($q) => $q->whereNotNull('opened_at'),
            ])->latest('id')->limit(50)->get()->map(fn (Campaign $c) => [
                ...$c->only(['id', 'title_en', 'body_en', 'audience', 'audience_value', 'status', 'sent', 'failed', 'opened']),
                'scheduled_at' => $c->scheduled_at->timezone(Campaigns::TIMEZONE)->format('Y-m-d H:i'),
            ]),
            'groups' => CustomerGroup::orderBy('name')->get(['id', 'name']),
            'segments' => CustomerSegments::ALL,
            'limits' => Campaigns::limits(),
            'configured' => $fcm->configured(),
        ]);
    }

    public function store(Request $request, Campaigns $campaigns, Fcm $fcm)
    {
        $data = $request->validate([
            'title_en' => ['required', 'string', 'max:80'],
            'title_bn' => ['nullable', 'string', 'max:80'],
            'body_en' => ['required', 'string', 'max:200'],
            'body_bn' => ['nullable', 'string', 'max:200'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'link' => ['required', 'string', 'max:100', 'regex:#^(/|/shop/p/\d+|/\?category=\d+|/pages/[a-z0-9-]+)$#'],
            'audience' => ['required', 'in:everyone,accounts,group,segment'],
            'audience_value' => ['nullable', 'required_if:audience,group,segment',
                Rule::when($request->input('audience') === 'group', ['exists:customer_groups,id']),
                Rule::when($request->input('audience') === 'segment', [Rule::in(CustomerSegments::ALL)])],
            // Empty means now. The time is typed in Dhaka time.
            'scheduled_at' => ['nullable', 'date'],
            'test' => ['boolean'],
        ], ['link.regex' => __('Check the number or page name.')]);
        $test = (bool) ($data['test'] ?? false);
        // A double click or a resent form must not make a second campaign.
        $repeat = 'campaign:'.md5(json_encode([$request->user()->id, \Illuminate\Support\Arr::except($data, ['image', 'test'])]));
        unset($data['test'], $data['image']);
        $data['scheduled_at'] = ! empty($data['scheduled_at'])
            ? Carbon::parse($data['scheduled_at'], Campaigns::TIMEZONE)->setTimezone(config('app.timezone'))
            : now();
        if ($request->hasFile('image')) {
            $data['image'] = Images::store($request->file('image'), 'campaigns', 'public', 1200, 85, 'image');
        }

        if ($test) {
            $fcm->configured() || throw ValidationException::withMessages(['test' => __('Push is not set up yet, so nothing can be sent.')]);
            $devices = PushToken::where('user_id', $request->user()->id)->get();
            $sent = $devices->filter(fn (PushToken $d) => $campaigns->push(new Campaign($data), $d))->count();
            $sent || throw ValidationException::withMessages(['test' => __('Nothing was sent. Turn on notifications on your own phone or browser first.')]);

            return back()->with('success', __('Test sent.'));
        }

        \Illuminate\Support\Facades\Cache::add($repeat, 1, 60) || throw ValidationException::withMessages(['title_en' => __('This campaign was just saved.')]);
        Campaign::create($data + ['audience_value' => null, 'created_by' => $request->user()->id]);

        return back()->with('success', $fcm->configured() ? __('Campaign saved.') : __('Campaign saved. It is held until push is set up.'));
    }

    public function cancel(Campaign $campaign)
    {
        Campaign::whereKey($campaign->id)->where('status', 'scheduled')->update(['status' => 'cancelled']);

        return back();
    }

    public function limits(Request $request)
    {
        Campaigns::saveLimits(array_map('intval', $request->validate([
            'per_week' => ['required', 'integer', 'between:1,14'],
            'quiet_from' => ['required', 'integer', 'between:0,23'],
            'quiet_to' => ['required', 'integer', 'between:0,23'],
        ])));

        return back()->with('success', __('Saved.'));
    }
}

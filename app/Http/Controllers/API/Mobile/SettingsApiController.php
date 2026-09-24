<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SettingsApiController extends Controller
{
    public function profile(Request $request)
    {
        return response()->json([
            'data' => MobileData::user($request->user()),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user()->id)],
        ]);

        $user = $request->user();
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => MobileData::user($user),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $request->user()->update(['password' => $data['password']]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function whatsapp()
    {
        $row = BusinessSetting::query()->where('key', 'whatsapp')->first();
        $value = $row?->value;

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            $value = [];
        }

        return response()->json([
            'data' => [
                'delivery_man_phone' => $value['delivery_man_phone'] ?? '',
                'delivery_man_message' => $value['delivery_man_message'] ?? '',
            ],
        ]);
    }

    public function updateWhatsapp(Request $request)
    {
        $data = $request->validate([
            'delivery_man_phone' => ['nullable', 'string', 'max:30'],
            'delivery_man_message' => ['nullable', 'string', 'max:2000'],
        ]);

        $payload = [
            'delivery_man_phone' => $data['delivery_man_phone'] ?? '',
            'delivery_man_message' => $data['delivery_man_message'] ?? '',
        ];

        BusinessSetting::query()->updateOrCreate(
            ['key' => 'whatsapp'],
            ['value' => $payload]
        );

        return response()->json([
            'message' => 'WhatsApp settings updated successfully.',
            'data' => $payload,
        ]);
    }
}

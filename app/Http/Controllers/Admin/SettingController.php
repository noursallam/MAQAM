<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\Otp\SmsMisrService;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $settings = SystemSetting::orderBy('group')->orderBy('key')->get()->groupBy('group');
        $smsConfigured = app(SmsMisrService::class)->isConfigured();

        return view('admin.settings.index', compact('settings', 'smsConfigured'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string'],
            'settings.otp_channel' => ['sometimes', Rule::in(config('otp.channels'))],
        ]);

        foreach ($data['settings'] as $key => $value) {
            SystemSetting::where('key', $key)->update(['value' => $value ?? '']);
            Cache::forget("setting.{$key}");
        }

        return back()->with('success', __('admin.success'));
    }
}

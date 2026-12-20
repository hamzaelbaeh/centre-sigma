<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\WebPush;
use Illuminate\Http\Request;

/** A phone/computer turns on Chrome notifications for the logged-in account. */
class PushController extends Controller
{
    public function subscribe(Request $request)
    {
        abort_unless(WebPush::enabled(), 503);
        $data = $request->validate([
            'endpoint' => 'required|url|max:2000',
            'keys.p256dh' => 'required|string|max:255',
            'keys.auth' => 'required|string|max:255',
        ]);
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'user_agent' => substr((string) $request->userAgent(), 0, 250),
            ]
        );
        $sent = WebPush::toUsers([$request->user()], 'تم تفعيل الإشعارات ✅', 'غادي توصلك التذكيرات ديال الحصص فهاد الجهاز.', route('sessions.index'));
        return response()->json(['ok' => true, 'test_sent' => $sent > 0]);
    }

    public function unsubscribe(Request $request)
    {
        $endpoint = (string) $request->input('endpoint');
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
        return response()->json(['ok' => true]);
    }
}

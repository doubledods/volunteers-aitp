<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Invite;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

// Lets n8n invite accepted volunteers. The key can create invites and nothing else.
class InviteAPIController extends Controller
{
    const PER_MINUTE = 120;

    // Wrong keys only count against each other, so they can't block the right one
    const WRONG_KEYS_PER_MINUTE = 30;

    public function create(Request $request)
    {
        if(!Setting::oneTapSetup())
        {
            return response()->json(['message' => 'Not found.'], 404);
        }

        if(!$this->hasValidKey($request))
        {
            $limited = RateLimiter::tooManyAttempts('invite-api-wrong-key', self::WRONG_KEYS_PER_MINUTE);
            RateLimiter::hit('invite-api-wrong-key', 60);

            return $limited
                ? response()->json(['message' => 'Too many requests.'], 429)
                : response()->json(['message' => 'Wrong or missing key.'], 401);
        }

        if(RateLimiter::tooManyAttempts('invite-api', self::PER_MINUTE))
        {
            return response()->json(['message' => 'Too many requests. Try again in a minute.'], 429);
        }

        RateLimiter::hit('invite-api', 60);

        // Anything else that was sent is ignored
        $input = $request->only(['email', 'full_name', 'display_name', 'phone']);

        foreach($input as $name => $value)
        {
            if(is_string($value) || is_int($value))
            {
                $input[$name] = trim(\App\Helpers::withoutEmoji((string) $value));
            }
        }

        $validator = Validator::make($input,
        [
            'email' => 'required|string|email|max:255',
            'full_name' => 'required|string|max:255',
            'display_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
        ]);

        if($validator->fails())
        {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $email = Invite::normalizeEmail($input['email']);

        // Never a link that logs someone in: this one sits in Listmonk and in an email
        if(Invite::accountFor($email))
        {
            $event = Event::ongoingOrUpcoming();
            $link = rtrim(config('app.site_url'), '/') . '/login' . ($event ? '?event=' . $event->id : '');

            return response()->json(['status' => 'existing', 'link' => $link], 200, [], JSON_UNESCAPED_SLASHES);
        }

        try
        {
            list($invite, $link) = Invite::issue($email, $input);
        }
        catch(QueryException $exception)
        {
            // The full error would put their name, email and phone in the log
            Log::error('Could not save an invite: database error ' . $exception->getCode());

            return response()->json(['message' => 'The portal could not save the invite. Try again.'], 503);
        }

        return response()->json(
        [
            'status' => 'invited',
            'link' => $link,
            'expires_at' => $invite->expires_at->toIso8601String(),
        ], 201, [], JSON_UNESCAPED_SLASHES);
    }

    private function hasValidKey(Request $request)
    {
        $expected = config('app.invite_api_key');

        return Setting::inviteKeyIsSet() && hash_equals($expected, (string) $request->bearerToken());
    }
}

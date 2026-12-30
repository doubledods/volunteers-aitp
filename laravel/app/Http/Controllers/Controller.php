<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Auth\Guard;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Models\Event;

abstract class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * The Guard implementation.
     *
     * @var \Illuminate\Contracts\Auth\Guard
     */

    protected $auth;

    public function __construct(Guard $auth)
    {
        $this->auth = $auth;
    }

    // Where to send someone who has just logged in
    protected function redirectAfterLogin($request)
    {
        // Check if an event ID was passed into the URL
        $urlEvent = $request->input('event');

        if(is_numeric($urlEvent))
        {
            $event = Event::find($urlEvent);

            if(!empty($event))
            {
                return redirect('/event/' . $event->id);
            }
        }

        // Check if there's an ongoing or upcoming event to redirect the user to
        $event = Event::ongoingOrUpcoming();

        if(!empty($event))
        {
            return redirect('/event/' . $event->id);
        }

        // Fall back to the main page
        return redirect('/');
    }
}

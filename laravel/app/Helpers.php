<?php

namespace App;

class Helpers
{
    /**
     * display name Helper
     * Return the user's display name (stored as burner_name), falling back to their username.
     * If an alternative is given, it is used instead of the empty string.
     * If the alternative is a boolean false, it uses the users user name.
     * @param  User   $user         the user (non-null)
     * @param  string $alternative  the alternative display name
     * @return string               the appropriate display name
     */
    public static function displayName($user, string $alternative = '')
    {
        if ($user === null)
        {
            return $alternative;
        }

        // assume the display name will be the user name
        $display_name = $user->name;

        // if there exists a display name (the burner_name field), use it as the display name instead.
        if (!is_null($user->data) && !is_null($user->data->burner_name))
        {
            if (trim($user->data->burner_name) !== "")
            {
                $display_name = $user->data->burner_name;
            }
        }

        return $display_name;
    }

    /**
     * Shortest clear way to write a shift's time, for small spaces like the schedule:
     * "3–5 pm", "5:30–7 pm", "11 am–1 pm"
     * @param  string $start  start time, HH:MM or HH:MM:SS
     * @param  string $end    end time, HH:MM or HH:MM:SS
     * @return string
     */
    public static function shortTimeRange($start, $end)
    {
        $start = strtotime($start);
        $end = strtotime($end);

        // Leave out the minutes when they are :00
        $short = function($time)
        {
            return date(date('i', $time) === '00' ? 'g' : 'g:i', $time);
        };

        // Say am or pm once if both times share it. Shifts that run past midnight always show both.
        $sameHalf = date('a', $start) === date('a', $end) && $start < $end;

        return $short($start) . ($sameHalf ? '' : date(' a', $start)) . '–' . $short($end) . date(' a', $end);
    }

    /**
     * Mail sender Helper
     * Sends an email and catches exceptions
     * @param string    $view       The name of the view containing the email
     * @param array     $data       Array of data to pass to the view
     * @param Closure   $callback   Closure which recieves the email instance
     */
    public static function sendMail($view, $data, $callback)
    {
        try
        {
            \Mail::send($view, $data, $callback);
        }
        catch(\Exception $exception)
        {
            if (config('app.debug'))
            {
                throw $exception;
            }
            \Log::error($exception);

            app('request')->session()->flash('warning', "Unable to send email, SMTP error. Please notify the administrator of this volunteer database.");
        }
    }
    /**
     * Everything an admin needs to match a volunteer to an outside record
     * (NocoDB, a spreadsheet, etc). Used by the admin alert emails.
     */
    public static function volunteerDetails($user)
    {
        if ($user === null)
        {
            return [
                'volunteer_id' => 'unknown',
                'volunteer_username' => 'unknown',
                'volunteer_email' => 'unknown',
                'volunteer_burner_name' => 'unknown',
                'volunteer_display_name' => 'Unknown volunteer',
                'volunteer_profile_url' => null,
            ];
        }

        $burner_name = optional($user->data)->burner_name;

        return [
            'volunteer_id' => $user->id,
            'volunteer_username' => $user->name,
            'volunteer_email' => $user->email,
            'volunteer_burner_name' => (trim((string) $burner_name) !== '') ? $burner_name : '(none)',
            'volunteer_display_name' => self::displayName($user),
            'volunteer_profile_url' => url('/user/' . $user->id),
        ];
    }
}

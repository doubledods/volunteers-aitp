<?php

namespace App;

use Carbon\Carbon;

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
     * A date people can read at a glance: "Fri, Mar 19, 2027"
     * @param  string $date  anything Carbon can parse, usually YYYY-MM-DD
     * @return string        the date, or an empty string if there isn't one
     */
    public static function niceDate($date)
    {
        return empty($date) ? '' : Carbon::parse($date)->format('D, M j, Y');
    }

    /**
     * An event's dates: "Sat, Mar 20, 2027" or "Fri, Mar 19 – Sun, Mar 21, 2027"
     * @param  string $start  first day
     * @param  string $end    last day
     * @return string
     */
    public static function niceDateRange($start, $end)
    {
        $first = Carbon::parse($start);
        $last = Carbon::parse($end);

        if($first->isSameDay($last))
        {
            return self::niceDate($first);
        }

        // Say the year once when both days share it
        return $first->format($first->year === $last->year ? 'D, M j' : 'D, M j, Y') . ' – ' . self::niceDate($last);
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
     * The database connection stores up to 3 bytes per character, and cuts text
     * off at the first emoji. Take emoji out so the rest of a name survives.
     * Accents, Japanese, Korean and so on are kept.
     * @param  string $text
     * @return string
     */
    public static function withoutEmoji($text)
    {
        return (string) preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200D}]/u', '', $text);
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

            app('request')->session()->flash('warning', "Unable to send email, SMTP error. Please notify the administrator of the Volunteer Portal.");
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

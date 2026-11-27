<h1>Hi {{ $user_name }}!</h1>

<p>
    There was a scheduling change and you were removed from the {{ $shift_name }} shift on {{ $shift_date }} at {{ $shift_time }}.
    If you'd like reshedule, click here:
      <a href="{{ config('app.site_url') . '/event/' . $slot->schedule->department->event->id }}">
        {{ config('app.site_name') }}
      </a>.
</p>

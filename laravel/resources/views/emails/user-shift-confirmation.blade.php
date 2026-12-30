<h1>You're signed up for a {{ $shift_name }} shift at {{ $event_name }}!</h1>
<p>
    Your shift will take place on {{ $start_date}} between {{ $start_time }} and {{ $end_time }}.
</p>
<p>
    We'll email your ticket voucher 2–3 weeks before the event.
</p>
<p>
    If you did NOT sign up for this shift or would like to CANCEL this shift, <a href="{{ config('app.site_url').'/slot/'.$slot->id.'/view' }}">click here</a>.
</p>
<p>
    Otherwise, we look forward to seeing you there!
</p>

{{--
    Phone, emergency contact and birthday, with their helper text.

    Shown on two pages, so a change here changes both:
      - the setup page behind a personal link   (pages/welcome.blade.php)
      - Additional Profile Information          (pages/profile/edit-data.blade.php)

    $values holds what to fill in: a user's saved data, an invite, or nothing.
--}}

@include('partials/form/text',
[
    'name' => 'phone',
    'label' => 'Your Phone Number',
    'help' => "Only shared with event staff, so we can reach you about your shifts.",
    'value' => $values->phone ?? '',
    'limit' => 255,
])

@include('partials/form/text',
[
    'name' => 'emergency_name',
    'label' => 'Emergency Contact',
    'help' => "Optional. Someone we can call if something happens to you at the event.",
    'value' => $values->emergency_name ?? '',
    'limit' => 255,
])

@include('partials/form/text',
[
    'name' => 'emergency_phone',
    'label' => 'Emergency Contact Phone Number',
    'help' => "Optional. We only use this in an emergency.",
    'value' => $values->emergency_phone ?? '',
    'limit' => 255,
])

@include('partials/form/date',
[
    'name' => 'birthday',
    'label' => 'Your Birthday',
    'placeholder' => 'YYYY-MM-DD',
    'help' => "Optional. Only event staff can see this. We use it for volunteer statistics.",
    'value' => $values->birthday ?? '',
])

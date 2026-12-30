<!DOCTYPE html>
<html>
    <head>
        <title>AITP Volunteer Portal</title>
        <link rel="icon" href="/img/favicon.ico">
        <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">

        <!-- Bootstrap styles (without bootstrap-theme, which adds gradients and shadows) -->
        <link rel="stylesheet" href="/css/bootstrap.min.css">

        <!-- Custom styles and scripts, built by Vite into public/build (npm run build) -->
        @vite(['resources/css/main.scss', 'resources/app.js'])

        <!-- Mobile friendly viewport -->
        <meta name="viewport" content="width=device-width, initial-scale=1">
    </head>
    <body>
        @include('partials/header')

        {{-- Pages can set 'width' to content-narrow (short forms) or content-wide (schedules, big tables) --}}
        <section class="content @yield('width')">
            @if(Session::has('success'))
                <?php $success = Session::get('success'); ?>

                <div class="general-alert alert alert-success" role="alert">
                    @if(is_array($success))
                        <b>{{ $success['title'] ?? 'Success!'}}</b> {{ $success['message'] ?? '' }}
                    @else
                        <b>Success!</b> {{ $success }}
                    @endif
                </div>
            @endif

            @if(Session::has('error'))
                <div class="general-alert alert alert-danger" role="alert">
                    <b>Error!</b> {{ Session::get('error') }}
                </div>
            @endif

            @if(Session::has('warning'))
                <div class="general-alert alert alert-warning" role="alert">
                    <b>Warning:</b> {{ Session::get('warning')}}
                </div>
            @endif

            @yield('content')
        </section>

        @include('partials/footer')

        <!-- Media query elements for js -->
        <div class="mobile hidden-md hidden-lg"></div>
        <div class="desktop hidden-xs hidden-sm"></div>
    </body>
</html>

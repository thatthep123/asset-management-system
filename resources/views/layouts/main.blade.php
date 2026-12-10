<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name', 'AssetPro') }}</title>

        <!-- Fonts (Prompt Font สำหรับภาษาไทยที่ทันสมัยและอ่านง่าย) -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">

        <style>
            body {
                font-family: 'Prompt', sans-serif;
            }
        </style>

        @vite(['resources/css/app.css', 'resources/css/layout.css', 'resources/css/custom.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="app-wrapper">
            <div>
                @include('layouts.navigation')

                <!-- Page Heading -->
                @if (View::hasSection('header'))
                    <header class="app-header page-header">
                        <div class="app-header-inner">
                            @yield('header')
                        </div>
                    </header>
                @endif

                <!-- Page Content -->
                <main class="app-main page-content">
                    @include('layouts.partials.flash-messages')
                    @yield('content')
                </main>
            </div>

            <!-- Footer -->
            <footer class="app-footer page-footer">
                ระบบจัดการและยืม-คืนครุภัณฑ์องค์กร &bull; วิชา 954348 Term Project &bull; พัฒนาด้วย Laravel & Blade
            </footer>
        </div>
    </body>
</html>

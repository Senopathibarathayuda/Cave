<!doctype html>
<html lang='id'>
<head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><meta name='csrf-token' content='{{ csrf_token() }}'><title>Cave</title><link rel='stylesheet' href='{{ asset('cafe/styles.css').'?v=qris1' }}'></head>
<body data-mode='live' data-role='{{ $role }}' data-page='{{ $page }}' data-assets='{{ asset('cafe') }}' data-base='{{ url('/cafe') }}' data-api='{{ url('/data') }}' data-user='{{ auth()->id() }}'>
@yield('content')
<noscript>Aktifkan JavaScript untuk menggunakan Cave.</noscript>
<script src='{{ asset('cafe/app.js').'?v=qris1' }}' defer></script>
</body></html>

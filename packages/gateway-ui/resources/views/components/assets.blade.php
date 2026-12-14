@props(['baseUrl' => asset('vendor/gateway-ui')])

@once
    <link rel="stylesheet" href="{{ rtrim($baseUrl, '/') }}/gateway-ui.css">
    <script src="{{ rtrim($baseUrl, '/') }}/gateway-ui.js" defer></script>
@endonce

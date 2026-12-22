<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ config('app.name', 'Compliance Management System') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-dark.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-dark.png') }}" media="(prefers-color-scheme: light)">
    <link rel="icon" type="image/png" href="{{ asset('images/gateway-favicon-light.png') }}" media="(prefers-color-scheme: dark)">

    @vite(['resources/css/app.css', 'resources/css/utilities.css', 'resources/js/app.js'])

    <style>
        :root {
            --gateway-red: #f21f3a;
            --gateway-navy: #03111e;
            --gateway-navy-light: #081c2d;
            --gateway-text: #f7fafc;
            --gateway-muted: #b9c4d2;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-width: 320px;
            margin: 0;
            color: var(--gateway-text);
            font-family: 'Inter', Arial, Helvetica, sans-serif;
            background:
                linear-gradient(145deg, transparent 0 20%, rgba(242, 31, 58, .7) 20.1% 20.3%, transparent 20.5%),
                linear-gradient(160deg, transparent 0 72%, rgba(17, 93, 182, .55) 72.1% 72.35%, transparent 72.6%),
                linear-gradient(168deg, transparent 0 87%, rgba(242, 31, 58, .7) 87.1% 87.25%, transparent 87.5%),
                radial-gradient(circle at 50% 5%, rgba(19, 52, 79, .65), transparent 34%),
                linear-gradient(135deg, #01070d, var(--gateway-navy) 55%, #061522);
        }

        .gateway-auth-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 18px;
            position: relative;
            overflow: hidden;
        }

        .gateway-auth-page::before,
        .gateway-auth-page::after {
            content: "";
            position: fixed;
            pointer-events: none;
            inset: 0;
        }

        .gateway-auth-page::before {
            background: linear-gradient(141deg, transparent 0 17%, rgba(242, 31, 58, .55) 17.1% 17.2%, transparent 17.35%);
            opacity: .75;
        }

        .gateway-auth-card {
            width: min(100%, 440px);
            padding: 38px 36px 28px;
            border: 1px solid var(--gateway-red);
            border-radius: 16px;
            background: linear-gradient(155deg, rgba(8, 28, 45, .98), rgba(2, 14, 25, .98));
            box-shadow: 0 25px 60px rgba(0, 0, 0, .48);
            position: relative;
            z-index: 1;
        }

        .gateway-brand {
            text-align: center;
            margin-bottom: 28px;
        }

        .gateway-logo-wrap {
            width: 98px;
            height: 98px;
            margin: 0 auto 18px;
            padding: 8px;
            border-radius: 50%;
            background: #fff;
            border: 3px solid var(--gateway-red);
            display: grid;
            place-items: center;
        }

        .gateway-logo-wrap img {
            max-width: 78px;
            max-height: 58px;
            object-fit: contain;
        }

        .gateway-brand h1 {
            margin: 0;
            color: #fff;
            font-size: 29px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .gateway-brand p {
            margin: 8px 0 0;
            color: #dce5ef;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .gateway-sign-in-text {
            color: var(--gateway-muted);
            text-align: center;
            font-size: 14px;
            margin: 0 0 24px;
        }

        .gateway-label {
            display: block;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            margin: 0 0 8px;
        }

        .gateway-input {
            width: 100%;
            min-height: 52px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #f8fafc;
            color: #0f172a;
            padding: 0 15px;
            outline: none;
            font-size: 14px;
        }

        .gateway-input:focus {
            border-color: var(--gateway-red);
            box-shadow: 0 0 0 3px rgba(242, 31, 58, .18);
        }

        .gateway-field {
            margin-bottom: 18px;
        }

        .gateway-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
            margin: 4px 0 24px;
            font-size: 13px;
        }

        .gateway-link {
            color: #fff;
            font-weight: 700;
            text-decoration: none;
        }

        .gateway-link:hover {
            color: #ff6a7d;
        }

        .gateway-submit {
            width: 100%;
            border: 0;
            border-radius: 8px;
            background: var(--gateway-red);
            color: #fff;
            min-height: 52px;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 10px 22px rgba(242, 31, 58, .25);
        }

        .gateway-submit:hover {
            background: #d91932;
        }

        .gateway-error {
            margin: 6px 0 0;
            color: #ff9aa8;
            font-size: 12px;
        }

        .gateway-status {
            margin-bottom: 18px;
            color: #8ff0af;
            text-align: center;
            font-size: 13px;
        }

        .gateway-footer {
            color: #9caab8;
            font-size: 11px;
            text-align: center;
            line-height: 1.7;
            margin-top: 26px;
        }

        @media (max-width: 640px) {
            .gateway-input {
                font-size: 1rem;
            }
        }

        @media (max-width: 520px) {
            .gateway-auth-card {
                padding: 30px 22px 24px;
            }
        }
    </style>
</head>

<body>
    <main class="gateway-auth-page">
        {{ $slot }}
    </main>
</body>

</html>

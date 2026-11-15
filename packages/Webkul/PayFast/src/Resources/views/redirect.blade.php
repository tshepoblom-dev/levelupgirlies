<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>@lang('payfast::app.shop.redirecting')</title>
</head>
<body>
    <p>@lang('payfast::app.shop.redirecting')</p>

    <form action="{{ $action }}" id="payfast_checkout" method="POST">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach

        <noscript>
            <button type="submit">@lang('payfast::app.shop.continue')</button>
        </noscript>
    </form>

    <script>
        document.getElementById('payfast_checkout').submit();
    </script>
</body>
</html>

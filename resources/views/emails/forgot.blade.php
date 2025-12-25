<!doctype html>
<html lang="en">
<head>

</head>
<body>

Hello {{ $userInfo->name }}, <br>
Your password reset link is: <br>
<a href="{{ $reset_link }}">{{ $reset_link }}</a>

<br><br>
Regards, <br>
{{ env('APP_NAME') }}

</body>
</html>

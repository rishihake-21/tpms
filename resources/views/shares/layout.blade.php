<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>@yield('title') · Campus recruitment</title>
<link rel="stylesheet" href="{{ asset('css/drive-share.css') }}">
</head>
<body class="hr-page">
<header><div class="hr-wrap"><strong>{{ config('tpms.brand','Sanjivani University') }}</strong><span>Training &amp; Placement Office</span></div></header>
<main class="hr-wrap">
@yield('body')
</main>
</body>
</html>

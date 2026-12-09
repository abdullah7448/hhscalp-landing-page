<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Admin login</title>
<link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<form class="login" method="post" action="{{ route('admin.login.submit') }}">
  @csrf
  <h1 style="font-size:20px;margin:0 0 16px">{{ setting('store.name') }} — Admin</h1>
  @if($errors->any())<div class="alert err">{{ $errors->first() }}</div>@endif
  <div class="fg"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
  <div class="fg"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
  <label class="chk"><input type="checkbox" name="remember" value="1"> Remember me</label>
  <button class="btn p" type="submit" style="width:100%;justify-content:center;padding:10px">Log in</button>
</form>
</body>
</html>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-white">
    <div class="min-h-screen flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-2xl rounded-3xl border border-white/10 bg-white/5 backdrop-blur-xl shadow-2xl p-8">
            <p class="text-sm uppercase tracking-[0.3em] text-emerald-300">Logged in</p>
            <h1 class="mt-3 text-3xl font-semibold">Welcome, {{ auth()->user()?->getAuthIdentifier() }}</h1>
            <p class="mt-2 text-sm text-slate-300">You are authenticated with the SYUSRMAS user table.</p>

            <form method="POST" action="{{ route('logout') }}" class="mt-8">
                @csrf
                <button type="submit" class="rounded-2xl bg-white px-5 py-3 font-semibold text-slate-950 transition hover:bg-slate-200">
                    Logout
                </button>
            </form>
        </div>
    </div>
</body>
</html>
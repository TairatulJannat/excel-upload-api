<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-white">
    <div class="min-h-screen flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-md rounded-3xl border border-white/10 bg-white/5 backdrop-blur-xl shadow-2xl p-8">
            <div class="mb-8">
                <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">Salary Upload API</p>
                <h1 class="mt-3 text-3xl font-semibold">Sign in with SYUSRMAS</h1>
                <p class="mt-2 text-sm text-slate-300">Use your database username and encrypted password.</p>
            </div>

            @if ($errors->any())
                <div class="mb-6 space-y-2">
                    @foreach ($errors->all() as $error)
                        <div class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-200">
                            {{ $error }}
                        </div>
                    @endforeach
                </div>
            @endif

            @if (session('warning'))
                <div class="mb-6 rounded-2xl border border-amber-400/30 bg-amber-400/10 p-4 text-sm text-amber-100">
                    {{ session('warning') }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="username" class="mb-2 block text-sm font-medium text-slate-200">Username</label>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        value="{{ old('username') }}"
                        maxlength="6"
                        autocomplete="username"
                        class="w-full rounded-2xl border border-white/10 bg-slate-900/80 px-4 py-3 text-white placeholder:text-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
                        placeholder="6-digit user id"
                    >
                </div>

                <div>
                    <label for="password" class="mb-2 block text-sm font-medium text-slate-200">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        class="w-full rounded-2xl border border-white/10 bg-slate-900/80 px-4 py-3 text-white placeholder:text-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
                        placeholder="Enter password"
                    >
                </div>

                <label class="flex items-center gap-3 text-sm text-slate-300">
                    <input
                        type="checkbox"
                        name="remember"
                        value="1"
                        class="h-4 w-4 rounded border-white/20 bg-slate-900 text-cyan-400 focus:ring-cyan-400/30"
                    >
                    Remember me
                </label>

                <button
                    type="submit"
                    class="w-full rounded-2xl bg-cyan-400 px-4 py-3 font-semibold text-slate-950 transition hover:bg-cyan-300"
                >
                    Login
                </button>
            </form>
        </div>
    </div>
</body>
</html>
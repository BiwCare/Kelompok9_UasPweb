<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $settings['nama_usaha'] ?? 'sewatani')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <header class="site-header">
        <div class="nav-shell">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark">SK</span>
                <span class="brand-name">{{ $settings['nama_usaha'] ?? 'sewatani' }}<small class="brand-tagline" title="{{ $settings['tagline'] ?? '' }}">{{ $settings['tagline'] ?? 'PERTANIAN' }}</small></span>
            </a>

            <nav class="main-nav">
                <a href="{{ route('catalog') }}" class="{{ request()->routeIs('catalog', 'equipment.*') ? 'active' : '' }}">Katalog</a>

                @auth
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.*') ? 'active' : '' }}">Dashboard admin</a>
                        <form method="POST" action="{{ route('logout') }}" class="nav-logout">
                            @csrf
                            <button type="submit" class="nav-login">Keluar</button>
                        </form>
                    @else
                        <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Pesanan saya</a>
                        <a href="{{ route('profile.edit') }}" class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">Profil</a>
                        <form method="POST" action="{{ route('logout') }}" class="nav-logout">
                            @csrf
                            <button type="submit" class="nav-login">Keluar</button>
                        </form>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="nav-login">Masuk</a>
                @endauth
            </nav>
        </div>
    </header>

    <main>
        @if (session('success'))
            <div class="flash-message" role="status" data-dismissible>
                <span>{{ session('success') }}</span>
                <button class="flash-close" type="button" data-dismiss-notification aria-label="Tutup notifikasi">×</button>
            </div>
        @endif
        @if ($errors->any())
            <div class="flash-message flash-error" role="alert" data-dismissible>
                <div>
                    <strong>Periksa kembali data yang diisi.</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                <button class="flash-close" type="button" data-dismiss-notification aria-label="Tutup notifikasi">×</button>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="footer-inner">
            <a class="brand footer-brand" href="{{ route('home') }}">
                <span class="brand-mark">SK</span>
                <span class="brand-name">{{ $settings['nama_usaha'] ?? 'sewatani' }}<small>PERTANIAN</small></span>
            </a>
            <p>{{ $settings['tagline'] ?? 'Alat tepat, panen lebih hebat.' }}</p>
            <div class="footer-contact">
                @if (filled($settings['nomor_whatsapp'] ?? null))
                    <span>WhatsApp: {{ $settings['nomor_whatsapp'] }}</span>
                @endif
                @if (filled($settings['alamat_usaha'] ?? null))
                    <span>{{ $settings['alamat_usaha'] }}</span>
                @endif
            </div>
        </div>
    </footer>
</body>
</html>

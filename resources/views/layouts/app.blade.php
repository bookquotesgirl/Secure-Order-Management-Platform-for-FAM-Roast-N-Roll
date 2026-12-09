
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="@yield('meta_description', 'Fam Burger and Pizza — good food, made like family.')">

    <title>@yield('title', 'Fam Burger and Pizza')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/style.css') }}">

    @stack('styles')
</head>

<body>

    <div class="announce-bar">
        <span>Hungry? We're cooking. 🍽️ Order your favorites today.</span>
        <a href="{{ route('menu.index') }}" class="announce-btn">
            Order Now
        </a>
    </div>

    <nav class="navbar">
        <div class="nav-container">

            <a href="{{ route('home') }}" class="logo">
                <h1>Fam Burger and Pizza</h1>
                <p>Feast for all</p>
            </a>

            <div class="nav-links" id="navLinks">
                <a href="{{ route('menu.index') }}">Menu</a>
                <a href="{{ route('home') }}#about">Our Story</a>
                <a href="{{ route('home') }}#locations">Locations</a>
                <a href="{{ route('home') }}#rewards">Rewards</a>

                @guest
                    <a href="{{ route('login') }}">Sign In</a>
                    <a href="{{ route('register') }}">Register</a>
                @endguest

                @auth
                    <a href="{{ route('orders.index') }}">My Orders</a>

                    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Logout</button>
    </form>
                @endauth
            </div>

        </div>
    </nav>

    <div class="nav-overlay" id="navOverlay"></div>

    <main>
        @if (session('status'))
            <div class="status-message">
                {{ session('status') }}
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="footer">
        <div class="footer-grid">

            <div class="footer-brand">
                <h3>Fam Burger and Pizza</h3>
                <p>Good food. Made like family.</p>
            </div>

            <div class="footer-col">
                <h4>Explore</h4>
                <a href="{{ route('menu.index') }}">Menu</a>
                <a href="{{ route('home') }}#about">Our Story</a>
                <a href="{{ route('home') }}#rewards">Rewards</a>
                <a href="{{ route('home') }}#locations">Locations</a>
            </div>

            <div class="footer-col">
                <h4>Contact</h4>
                <a href="{{ route('home') }}#locations">Call to Order</a>
                <a href="https://wa.me/251910492141"
                   target="_blank"
                   rel="noopener noreferrer">WhatsApp</a>
            </div>

            <div class="footer-col">
                <h4>Locations</h4>
                <span>Yerer Gulit</span>
                <span>Bole Bulbula</span>
            </div>

        </div>

        <p class="footer-bottom">
            &copy; {{ date('Y') }} Fam Burger and Pizza. All rights reserved.
        </p>
    </footer>

    @stack('scripts')

</body>
</html>


@extends('layouts.app')

@section('title', 'Fam Burger and Pizza | Good Food, Made Like Family')

@section('meta_description', 'Good food, made like family. Visit Fam Burger and Pizza at Yerer Gulit or Bole Bulbula, Addis Ababa.')

@section('content')

{{-- Hero section --}}
<section class="hero-new" id="home">
    <div class="hero-text">
        <h2 class="hero-headline">Good food.<br>Made like family.</h2>

        <p class="hero-sub">
            Hearty meals, familiar flavors, and a table waiting for you.
        </p>

        <div class="hero-btns">
            <a href="{{ route('menu.index') }}" class="btn-primary">
                View Menu →
            </a>

            <a href="#locations" class="btn-outline">
                Call to Order →
            </a>
        </div>

        <p class="hero-locations">
            📍 Yerer Gulit · Bole Bulbula
        </p>
    </div>

    <div class="hero-photo">
        <div class="photo-placeholder">
            <span class="placeholder-icon">📷</span>
            <span>Hero dish photo<br>coming soon</span>
        </div>

        <div class="hero-badge">Made fresh at FAM</div>
    </div>
</section>


{{-- Food categories --}}
<section class="mood-section">
    <h2 class="section-title">What are you in the mood for?</h2>

    <div class="mood-grid">

        <a href="{{ route('menu.index', ['filter' => 'breakfast']) }}" class="mood-card">
            <span class="mood-icon">☀️</span>
            <h3>Start your day</h3>
            <p>Breakfast & morning favorites</p>
            <span class="mood-link">Explore breakfast →</span>
        </a>

        <a href="{{ route('menu.index', ['filter' => 'chicken']) }}" class="mood-card">
            <span class="mood-icon">🍽️</span>
            <h3>A proper meal</h3>
            <p>Hearty lunch & dinner</p>
            <span class="mood-link">See meals →</span>
        </a>

        <a href="{{ route('menu.index', ['filter' => 'popular']) }}" class="mood-card">
            <span class="mood-icon">👨‍👩‍👧</span>
            <h3>For the table</h3>
            <p>Meals to share</p>
            <span class="mood-link">Explore →</span>
        </a>

        <a href="{{ route('menu.index', ['filter' => 'drinks']) }}" class="mood-card">
            <span class="mood-icon">🥤</span>
            <h3>Just something good</h3>
            <p>Drinks & lighter bites</p>
            <span class="mood-link">See drinks →</span>
        </a>

    </div>
</section>


{{-- FAM favorites --}}
<section class="favorites-section">
    <h2 class="section-title">The ones people come back for.</h2>

    <p class="section-subtitle">
        Four dishes our regulars order again and again
    </p>

    <div class="favorites-row">

        <div class="favorite-card">
            <div class="photo-placeholder small">
                <span class="placeholder-icon">📷</span>
                <span>Photo coming soon</span>
            </div>

            <div class="favorite-info">
                <h3>Special Pizza</h3>
                <p>The ultimate combo: beef, chicken, tuna, eggs, and olives.</p>

                <div class="favorite-footer">
                    <span class="favorite-price">900 ETB</span>
                    <a href="{{ route('menu.index', ['search' => 'Special pizza']) }}" class="favorite-order">
                        + Order
                    </a>
                </div>
            </div>
        </div>

        <div class="favorite-card">
            <div class="photo-placeholder small">
                <span class="placeholder-icon">📷</span>
                <span>Photo coming soon</span>
            </div>

            <div class="favorite-info">
                <h3>Special Double Burger</h3>
                <p>Double the beef, double the cheese, with extra toppings and sauce.</p>

                <div class="favorite-footer">
                    <span class="favorite-price">800 ETB</span>
                    <a href="{{ route('menu.index', ['search' => 'Special double burger']) }}" class="favorite-order">
                        + Order
                    </a>
                </div>
            </div>
        </div>

        <div class="favorite-card">
            <div class="photo-placeholder small">
                <span class="placeholder-icon">📷</span>
                <span>Photo coming soon</span>
            </div>

            <div class="favorite-info">
                <h3>Chicken Leg</h3>
                <p>Roasted chicken leg quarters seasoned with a blend of secret spices.</p>

                <div class="favorite-footer">
                    <span class="favorite-price">1100 ETB</span>
                    <a href="{{ route('menu.index', ['search' => 'Chicken leg']) }}" class="favorite-order">
                        + Order
                    </a>
                </div>
            </div>
        </div>

        <div class="favorite-card">
            <div class="photo-placeholder small">
                <span class="placeholder-icon">📷</span>
                <span>Photo coming soon</span>
            </div>

            <div class="favorite-info">
                <h3>Chicken Wraps</h3>
                <p>Succulent grilled chicken wrapped in a soft pita bread.</p>

                <div class="favorite-footer">
                    <span class="favorite-price">700 ETB</span>
                    <a href="{{ route('menu.index', ['search' => 'Chicken wraps']) }}" class="favorite-order">
                        + Order
                    </a>
                </div>
            </div>
        </div>

    </div>
</section>


{{-- Our story --}}
<section class="about" id="about">
    <div class="about-text">
        <h2>Our Story</h2>

        <p>
            Fam Burger and Pizza started with a simple idea:
            serve honest, delicious food in a space that feels like home.
        </p>

        <p><strong>Come as a guest, leave as family.</strong></p>
    </div>

    <div class="about-features">

        <div class="feature">
            <span>🌱</span>
            <div>
                <strong>Locally Sourced</strong><br>
                Supporting local farmers
            </div>
        </div>

        <div class="feature">
            <span>👨‍🍳</span>
            <div>
                <strong>Made Fresh Daily</strong><br>
                No frozen or processed foods
            </div>
        </div>

        <div class="feature">
            <span>🏠</span>
            <div>
                <strong>Family Owned</strong><br>
                Serving our community
            </div>
        </div>

    </div>
</section>


{{-- Why choose FAM --}}
<section class="why-section">
    <h2 class="section-title">Why people choose FAM</h2>

    <div class="why-grid">

        <div class="why-card">
            <span class="why-icon">🍳</span>
            <h3>Made with care</h3>
            <p>Food prepared with attention, not rushed out.</p>
        </div>

        <div class="why-card">
            <span class="why-icon">🍽️</span>
            <h3>Generous portions</h3>
            <p>Come hungry. Leave satisfied.</p>
        </div>

        <div class="why-card">
            <span class="why-icon">👨‍👩‍👧</span>
            <h3>Family-owned</h3>
            <p>A local restaurant built by a real family.</p>
        </div>

        <div class="why-card">
            <span class="why-icon">📍</span>
            <h3>Close to home</h3>
            <p>Find us in Yerer Gulit or Bole Bulbula.</p>
        </div>

    </div>
</section>


{{-- Reviews --}}
<section class="testimonials">
    <h2 class="section-title">Don't take our word for it.</h2>

    <div class="review-summary">
        <div class="review-stars">★★★★★</div>

        <div class="review-score">
            5.0 <span>out of 5</span>
        </div>

        <a href="https://www.google.com/maps/place/?q=place_id:ChIJDe15JiKbSxYRXneNpdTvfNU"
           target="_blank"
           rel="noopener noreferrer"
           class="review-link">
            See our reviews on Google →
        </a>
    </div>

    <div class="testimonial-grid">

        <div class="testimonial-card">
            <p class="testimonial-text">"Delicious food."</p>
            <div class="customer-name">— Google review</div>
        </div>

        <div class="testimonial-card testimonial-cta">
            <p>
                We're just getting started collecting reviews.
                If you've enjoyed a meal with us, we'd love to hear about it!
            </p>

            <a href="https://search.google.com/local/writereview?placeid=ChIJDe15JiKbSxYRXneNpdTvfNU"
               target="_blank"
               rel="noopener noreferrer"
               class="btn-outline">
                Leave a Review →
            </a>
        </div>

    </div>
</section>


{{-- Rewards --}}
<section class="rewards" id="rewards">
    <div class="rewards-inner">

        <div class="rewards-text">
            <h2>Eat. Earn. Come back.</h2>

            <p>
                Every meal gets you closer to your next reward —
                no card, no app to download.
            </p>

            <ul class="rewards-points">
                <li>🍽️ Spend <strong>10 ETB → Earn 1 point</strong></li>
                <li>🎁 Your points → your next meal</li>
                <li>⚡ Added automatically after checkout</li>
            </ul>

            <button class="btn-primary"
                    disabled
                    style="opacity:0.6; cursor:default;">
                Launching Soon
            </button>
        </div>

        <div class="rewards-card">
            <div class="rewards-card-icon">⭐</div>
            <div class="rewards-card-label">FAM Rewards</div>
            <div class="rewards-card-points">Coming Soon</div>
        </div>

    </div>
</section>


{{-- Locations --}}
<section class="locations-section" id="locations">
    <h2 class="section-title">Come find us.</h2>

    <div class="locations-grid">

        <div class="location-card">
            <h3>📍 Yerer Gulit Market</h3>

            <p>
                Between Fiker Restaurant and Beka Bakery<br>
                Addis Ababa, Ethiopia
            </p>

            <p class="location-hours">Mon–Sun 7:00 AM – 9:00 PM</p>
            <p class="location-phone">📞 (251) 910-492-141</p>

            <div class="location-btns">
                <a href="tel:+251910492141" class="btn-outline">Call</a>

                <a href="https://www.google.com/maps/place/?q=place_id:ChIJDe15JiKbSxYRXneNpdTvfNU"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn-primary">
                    Get Directions
                </a>
            </div>
        </div>

        <div class="location-card">
            <h3>📍 Bole Bulbula</h3>

            <p>
                93 Mazoria, in front of Jenboro Gym<br>
                Addis Ababa, Ethiopia
            </p>

            <p class="location-hours">Mon–Sun 7:00 AM – 9:00 PM</p>
            <p class="location-phone">📞 (251) 991-116-556</p>

            <div class="location-btns">
                <a href="tel:+251991116556" class="btn-outline">Call</a>

                <a href="https://share.google/VxVbWYnyw8o60W4xQ"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn-primary">
                    Get Directions
                </a>
            </div>
        </div>

    </div>
</section>


{{-- Final call to action --}}
<section class="cta-section">
    <h2>Hungry yet?</h2>
    <p>Your next meal is waiting.</p>

    <div class="cta-btns">
        <a href="#locations" class="cta-btn">Call to Order →</a>

        <a href="{{ route('menu.index') }}" class="cta-btn cta-btn-outline">
            View Menu →
        </a>
    </div>
</section>

@endsection

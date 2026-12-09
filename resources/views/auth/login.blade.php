
@extends('layouts.app')

@section('title', 'Sign In | Fam Burger and Pizza')

@section('content')
    <section class="menu-section">
        <div class="container">
            <h1>Welcome Back</h1>

            <p>Sign in to access your Fam Burger and Pizza account.</p>

            <form method="POST" action="{{ route('login.store') }}">
                @csrf

                <div>
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        autocomplete="username"
                    >
                    @error('email')
                        <p>{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        autocomplete="current-password"
                    >
                    @error('password')
                        <p>{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label>
                        <input type="checkbox" name="remember" value="1">
                        Remember me
                    </label>
                </div>

                <button type="submit">Sign In</button>
            </form>

            <p>
                Don't have an account?
                <a href="{{ route('register') }}">Create an account</a>
            </p>
        </div>
    </section>
@endsection

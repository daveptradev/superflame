@extends('layouts.app')

@section('content')

<div class="min-h-screen flex items-center justify-center px-6">

    <div class="max-w-md w-full bg-[#111] border border-gray-800 rounded-2xl p-8 text-center">

        <h1 class="text-2xl font-bold text-white mb-4">
            Verify Your Email
        </h1>

        <p class="text-gray-400 mb-6">
            @if (session('verificationFailed'))
                <span role="alert" class="text-red-400">
                    Your account is saved, but we couldn’t send the verification email.
                    Please try again in a few minutes using the button below.
                </span>
            @elseif (session()->has('verificationFailed'))
                We sent a verification link to your email. Check your inbox and spam folder.
            @else
                Please verify your email address. If you haven’t received a link, request another one below.
            @endif
        </p>

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <button
                class="w-full bg-red-600 py-3 rounded-xl hover:bg-red-700 transition">
                Resend Verification Email
            </button>
        </form>

    </div>

</div>

@endsection
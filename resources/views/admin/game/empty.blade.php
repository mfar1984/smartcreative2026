{{--
    A Games screen that has nothing on it yet.

    Shared by Challenges, Leaderboard, Winners and Players until each has its own
    view. It says what the screen is for and why it is empty, and offers no button
    that would lead nowhere.

    @param string $title
    @param string $crumb
    @param string $description
    @param string $icon
    @param string $emptyTitle
    @param string $emptyText
    @param bool   $enabled
    @param bool   $canSeeSettings
--}}
@extends('layouts.admin')

@section('title', $title)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ $crumb }}</span>
@endsection

@section('content')
    <x-admin.settings-shell :title="$title" :description="$description">

        @include('admin.game.partials.switch-notice')

        <div class="bg-white rounded-lg border border-gray-200 px-5 py-14 text-center">
            <x-admin.icon :name="$icon" class="w-10 h-10 mx-auto text-gray-300" />
            <p class="text-sm font-semibold text-gray-700 mt-3">{{ $emptyTitle }}</p>
            <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">{{ $emptyText }}</p>
        </div>
    </x-admin.settings-shell>
@endsection

@extends('layouts.admin')

@section('title', 'Puzzle Pictures')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span>Games</span>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Puzzle Pictures</span>
@endsection

@section('content')
    @php
        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $quiet = 'inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition';
    @endphp

    <x-admin.settings-shell
        title="Puzzle Pictures"
        description="The pictures the puzzle game cuts into pieces. They are usually uploaded on the challenge form; this is where one is renamed, retired or deleted."
        :back="route('admin.games.catalogue.index')">

        @include('admin.game.partials.switch-notice')

        @if ($puzzle && ! $puzzle->is_active)
            <div role="note" class="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-lg p-4 mb-5">
                <x-admin.icon name="power" class="w-5 h-5 shrink-0 text-amber-600 mt-0.5" />
                <p class="text-sm text-amber-900">
                    <span class="font-semibold">{{ $puzzle->name }} is switched off.</span>
                    Pictures can be uploaded and tried now. To offer the puzzle on the challenge form, switch it on in the
                    <a href="{{ route('admin.games.catalogue.index') }}" class="font-semibold underline hover:text-amber-950">Catalogue</a>.
                </p>
            </div>
        @endif

        @if ($canManage)
            <form action="{{ route('admin.games.pictures.store') }}" method="POST" enctype="multipart/form-data"
                  class="bg-white rounded-lg border border-gray-200 p-5 mb-6">
                @csrf

                <h2 class="text-sm font-bold text-gray-900">Upload A Picture</h2>
                <p class="text-xs text-gray-500 mt-1 max-w-2xl">
                    JPEG, PNG or WebP, up to {{ $mostMegabytes }} MB. At least 800 pixels on its shorter side is best; smaller ones (down to 480) are accepted and look soft.
                    An upright poster suits a phone best. The picture is shrunk to what a phone needs and
                    saved again; the file you upload is not kept.
                </p>

                <div class="grid gap-4 md:grid-cols-2 mt-4">
                    <div>
                        <label for="name" class="block text-sm font-semibold text-gray-700 mb-1.5">Name</label>
                        <input type="text" id="name" name="name" required maxlength="80" value="{{ old('name') }}"
                               placeholder="Borneo Expo 2026 poster" class="{{ $input }}">
                        <p class="text-xs text-gray-500 mt-1.5">Staff see this name on the challenge form and the round timetable. Players do not.</p>
                    </div>

                    <div>
                        <label for="picture" class="block text-sm font-semibold text-gray-700 mb-1.5">Picture</label>
                        <input type="file" id="picture" name="picture" required
                               accept="image/jpeg,image/png,image/webp"
                               class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer">
                    </div>
                </div>

                <label class="flex items-start gap-2.5 mt-4 text-sm text-gray-700">
                    <input type="checkbox" name="rights" value="1" required @checked(old('rights'))
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span>
                        The organiser owns this picture or has permission to use it, and it may be shown to the public.
                        <span class="block text-xs text-gray-500 mt-0.5">Your name is recorded against this confirmation.</span>
                    </span>
                </label>

                <div class="mt-4">
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-blue-600 bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm">
                        Upload
                    </button>
                </div>
            </form>
        @endif

        @if ($pictures->isEmpty())
            <div class="bg-white rounded-lg border border-gray-200 px-5 py-12 text-center">
                <x-admin.icon name="gamepad" class="w-10 h-10 mx-auto text-gray-300" />
                <p class="text-sm font-semibold text-gray-700 mt-3">No pictures yet</p>
                <p class="text-sm text-gray-500 mt-1 max-w-lg mx-auto">
                    The puzzle game needs at least one picture before it can be put on a challenge.
                    @unless ($canManage)
                        Uploading needs the "Upload, rename, retire and delete puzzle pictures" permission.
                    @endunless
                </p>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($pictures as $picture)
                    @php $challenges = $usedBy[$picture->id] ?? []; @endphp

                    <div class="bg-white rounded-lg border border-gray-200 overflow-hidden flex flex-col {{ $picture->isRetired() ? 'opacity-75' : '' }}">
                        <div class="bg-gray-100 flex items-center justify-center h-56">
                            <img src="{{ asset('storage/' . $picture->thumb_path) }}" alt="" loading="lazy"
                                 class="max-h-56 max-w-full object-contain">
                        </div>

                        <div class="p-4 flex-1 flex flex-col">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-semibold text-gray-900 break-words">{{ $picture->name }}</p>
                                @if ($picture->isRetired())
                                    <x-admin.badge tone="gray" :dot="true">Retired</x-admin.badge>
                                @else
                                    <x-admin.badge tone="green" :dot="true">Available</x-admin.badge>
                                @endif
                            </div>

                            <p class="text-xs text-gray-500 mt-1">
                                {{ $picture->width }} × {{ $picture->height }} px · {{ number_format($picture->bytes / 1024) }} KB
                                · {{ $picture->created_at?->format('d M Y') }}
                            </p>

                            @if ($picture->isSmall())
                                <p class="text-xs text-amber-700 mt-2">
                                    Small picture. It will look soft on a phone; best with {{ \App\Support\Games\Puzzle\PictureStore::SMALL_PICTURE_PIECES }} pieces or fewer.
                                </p>
                            @endif

                            @if ($picture->flat_from !== null)
                                <p class="text-xs text-amber-700 mt-2">
                                    Large plain areas. From about {{ $picture->flat_from }} pieces up, many pieces will look alike.
                                </p>
                            @endif

                            <p class="text-xs text-gray-500 mt-2">
                                @if ($challenges === [])
                                    Not on any challenge.
                                @else
                                    On {{ implode(', ', $challenges) }}.
                                @endif
                            </p>

                            <div class="mt-auto pt-4 flex flex-wrap items-center gap-2">
                                @if ($canTry && $puzzle)
                                    {{-- A new tab: the game takes the whole screen. Nothing is recorded. --}}
                                    <form action="{{ route('admin.games.catalogue.test', $puzzle) }}" method="GET" target="_blank" class="flex items-center gap-1.5">
                                        <input type="hidden" name="picture" value="{{ $picture->fileName() }}">
                                        <label for="pieces-{{ $picture->id }}" class="sr-only">Pieces</label>
                                        <select id="pieces-{{ $picture->id }}" name="pieces"
                                                class="rounded-lg border border-gray-300 px-2 py-1.5 text-xs text-gray-900">
                                            @foreach ($counts as $count)
                                                <option value="{{ $count }}" @selected($count === 20)>{{ $count }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-blue-600 bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 transition">
                                            <x-admin.icon name="gamepad" class="w-3.5 h-3.5" />
                                            Try
                                        </button>
                                    </form>
                                @endif

                                @if ($canManage)
                                    <form action="{{ route($picture->isRetired() ? 'admin.games.pictures.restore' : 'admin.games.pictures.retire', $picture) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="{{ $quiet }}">{{ $picture->isRetired() ? 'Bring Back' : 'Retire' }}</button>
                                    </form>

                                    @if ($challenges === [])
                                        <form action="{{ route('admin.games.pictures.destroy', $picture) }}" method="POST"
                                              onsubmit="return confirm('Delete this picture for good? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="{{ $quiet }} text-red-700 border-red-200 hover:bg-red-50">Delete</button>
                                        </form>
                                    @endif
                                @endif
                            </div>

                            @if ($canManage)
                                <details class="mt-3">
                                    <summary class="text-xs font-semibold text-blue-700 cursor-pointer">Rename</summary>
                                    <form action="{{ route('admin.games.pictures.update', $picture) }}" method="POST" class="mt-2 flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <label for="rename-{{ $picture->id }}" class="sr-only">New name</label>
                                        <input type="text" id="rename-{{ $picture->id }}" name="name" required maxlength="80"
                                               value="{{ $picture->name }}" class="{{ $input }} py-1.5">
                                        <button type="submit" class="{{ $quiet }}">Save</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <p class="text-xs text-gray-500 mt-4 max-w-2xl">
            A retired picture is not offered when a challenge is set up; challenges that already have it keep it.
            A picture can be deleted only while no challenge has it and no round has been played with it.
            Trying a picture records nothing.
        </p>
    </x-admin.settings-shell>
@endsection

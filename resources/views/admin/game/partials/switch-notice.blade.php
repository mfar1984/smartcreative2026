{{--
    Said on every Games screen while the module is switched off.

    Off is the state a new install starts in, and it is easy to forget: the admin
    screens all work, a challenge can be set up and opened, and nobody outside can
    reach any of it. Without this line the first sign is a player at the booth
    saying the link does not open.

    @param bool $enabled
    @param bool $canSeeSettings
--}}
@unless ($enabled)
    <div role="note" class="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-lg p-4 mb-5">
        <x-admin.icon name="power" class="w-5 h-5 shrink-0 text-amber-600 mt-0.5" />
        <p class="text-sm text-amber-900">
            <span class="font-semibold">Games are switched off.</span>
            Every public games page answers 404, so nobody outside can see or play anything.
            These admin screens work as normal, so a challenge can be prepared first.
            @if ($canSeeSettings)
                <a href="{{ route('admin.games.settings.index') }}" class="font-semibold underline hover:text-amber-950">Open Settings</a>
                to switch them on.
            @endif
        </p>
    </div>
@endunless

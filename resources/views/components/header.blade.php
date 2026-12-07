<header id="main-header" class="absolute top-0 left-0 right-0 z-50 transition-all duration-300 bg-transparent">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center py-2">
            <!-- Logo Section -->
            <div class="logo">
                <a href="{{ route('home') }}" class="flex items-center">
                    <img id="header-logo" src="{{ asset('images/header-logo.png') }}" alt="Smart Digital Creative Logo" style="width: 150px !important; height: auto !important;">
                </a>
            </div>
            
            <!-- Desktop Navigation Menu -->
            <nav class="hidden md:flex items-center space-x-8 text-sm">
                <a href="{{ route('home') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('home') ? 'text-blue-300' : '' }}">
                    Home
                </a>
                
                <div class="relative group">
                    <a href="{{ route('services') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition flex items-center {{ request()->routeIs('services*') ? 'text-blue-300' : '' }}">
                        Services
                        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </a>
                    <div class="absolute left-0 mt-2 w-64 bg-white rounded-md shadow-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200">
                        <div class="py-2">
                            <a href="{{ route('services.event-management') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                Event Management
                            </a>
                            <a href="{{ route('services.online-registration') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                Online Registration Solutions
                            </a>
                            <a href="{{ route('services.digital-creative') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                Digital Creative Solutions
                            </a>
                        </div>
                    </div>
                </div>
                
                <a href="{{ route('registration') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('registration*') ? 'text-blue-300' : '' }}">
                    Registration
                </a>
                
                <a href="{{ route('portfolio') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('portfolio') ? 'text-blue-300' : '' }}">
                    Portfolio
                </a>
                
                <a href="{{ route('shop') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('shop') ? 'text-blue-300' : '' }}">
                    Shop
                </a>
                
                {{-- Results.

                     Left out entirely while there is nothing behind it, the same rule
                     the basket below follows. A dropdown because the live table belongs
                     to one event and there can be more than one, so the menu has to say
                     which rather than guess. --}}
                @unless (App\Support\PublicResults::isEmpty())
                    <div class="relative group">
                        <a href="{{ App\Support\PublicResults::menuUrl() }}"
                           data-nav-link
                           class="text-white hover:text-blue-300 font-medium transition flex items-center gap-2 {{ request()->routeIs('events.ranking') || request()->routeIs('hall-of-fame') || request()->routeIs('archive') ? 'text-blue-300' : '' }}">

                            {{-- A match is being played, so the menu says so before
                                 anybody has to open anything. --}}
                            @if (App\Support\PublicResults::anyLive())
                                <span class="relative flex w-2 h-2" aria-hidden="true">
                                    <span class="absolute inline-flex w-full h-full rounded-full bg-red-400 opacity-75 animate-ping"></span>
                                    <span class="relative inline-flex w-2 h-2 rounded-full bg-red-500"></span>
                                </span>
                            @endif

                            Results

                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </a>

                        <div class="absolute left-0 mt-2 w-72 bg-white rounded-md shadow-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200">
                            <div class="py-2">
                                @foreach (App\Support\PublicResults::live() as $liveTournament)
                                    <a href="{{ route('events.ranking', $liveTournament->event->slug) }}"
                                       class="flex items-start gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                        <span class="relative flex w-2 h-2 mt-1.5 shrink-0" aria-hidden="true">
                                            <span class="absolute inline-flex w-full h-full rounded-full bg-red-400 opacity-75 animate-ping"></span>
                                            <span class="relative inline-flex w-2 h-2 rounded-full bg-red-500"></span>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-xs font-bold uppercase tracking-wide text-red-600">Live standings</span>
                                            <span class="block font-semibold leading-snug">{{ $liveTournament->event->title }}</span>
                                        </span>
                                    </a>
                                @endforeach

                                {{-- Divides what is happening now from what has already
                                     happened, and only when there is something on both
                                     sides of the line. --}}
                                @if (App\Support\PublicResults::anyLive() && (App\Support\PublicResults::hasHallOfFame() || App\Support\PublicResults::hasArchive()))
                                    <div class="my-1.5 border-t border-gray-100"></div>
                                @endif

                                @if (App\Support\PublicResults::hasHallOfFame())
                                    <a href="{{ route('hall-of-fame') }}"
                                       class="block px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                        <span class="font-semibold">Hall of Fame</span>
                                        <span class="block text-xs text-gray-500 mt-0.5">Every podium we have announced</span>
                                    </a>
                                @endif

                                @if (App\Support\PublicResults::hasArchive())
                                    <a href="{{ route('archive') }}"
                                       class="block px-4 py-2.5 text-sm text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                        <span class="font-semibold">Archive</span>
                                        <span class="block text-xs text-gray-500 mt-0.5">Every tournament we have finished</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endunless

                {{-- Games.

                     The same rule as Results and the basket: offered only while
                     there is something behind it. That means the Games master
                     switch is on AND a challenge is open or has just finished.
                     While the switch is off this asks one setting and nothing
                     else, and no link is drawn. --}}
                @unless (App\Support\Games\PublicGames::isEmpty())
                    <a href="{{ route('games') }}" data-nav-link
                       class="text-white hover:text-blue-300 font-medium transition flex items-center gap-2 {{ request()->routeIs('games', 'games.*') ? 'text-blue-300' : '' }}">
                        {{-- A round is being played this minute. --}}
                        @if (App\Support\Games\PublicGames::anyLive())
                            <span class="relative flex w-2 h-2" aria-hidden="true">
                                <span class="absolute inline-flex w-full h-full rounded-full bg-amber-300 opacity-75 animate-ping"></span>
                                <span class="relative inline-flex w-2 h-2 rounded-full bg-amber-400"></span>
                            </span>
                        @endif

                        Games
                    </a>
                @endunless

                <a href="{{ route('contact') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('contact') ? 'text-blue-300' : '' }}">
                    Contact
                </a>

                {{-- Only shown once something is in it. An empty basket icon on every
                     page is a permanent invitation to a page that says nothing. --}}
                @unless (App\Support\Cart::isEmpty())
                    <a href="{{ route('cart') }}" data-nav-link
                       class="relative inline-flex items-center gap-2 text-white hover:text-blue-300 font-medium transition"
                       aria-label="Your basket">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                        </svg>
                        <span class="inline-flex items-center justify-center min-w-5 h-5 rounded-full bg-blue-600 px-1.5 text-xs font-bold text-white tabular-nums">
                            {{ App\Support\Cart::count() }}
                        </span>
                    </a>
                @endunless
            </nav>
            
            <!-- Mobile Menu Toggle -->
            <button id="mobile-menu-toggle" class="md:hidden flex flex-col justify-center items-center w-10 h-10 space-y-1.5" aria-label="Toggle menu">
                <span class="block w-6 h-0.5 bg-white transition-all duration-300"></span>
                <span class="block w-6 h-0.5 bg-white transition-all duration-300"></span>
                <span class="block w-6 h-0.5 bg-white transition-all duration-300"></span>
            </button>
        </div>
    </div>

    <!-- Mobile Navigation Menu — outside the container so it spans full width -->
    <div id="mobile-menu" class="hidden md:hidden bg-gray-900 border-t border-gray-800 shadow-2xl">
        <div class="px-4 pt-3 pb-6 flex flex-col space-y-3">
                <a href="{{ route('home') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('home') ? 'text-blue-300' : '' }}">
                    Home
                </a>
                
                <div>
                    <button id="mobile-services-toggle" data-nav-link class="w-full text-left text-white hover:text-blue-300 font-medium transition flex items-center justify-between {{ request()->routeIs('services*') ? 'text-blue-300' : '' }}">
                        Services
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div id="mobile-services-submenu" class="hidden pl-4 mt-2 space-y-2">
                        <a href="{{ route('services.event-management') }}" data-nav-link class="block text-gray-200 hover:text-blue-300 transition">
                            Event Management
                        </a>
                        <a href="{{ route('services.online-registration') }}" data-nav-link class="block text-gray-200 hover:text-blue-300 transition">
                            Online Registration Solutions
                        </a>
                        <a href="{{ route('services.digital-creative') }}" data-nav-link class="block text-gray-200 hover:text-blue-300 transition">
                            Digital Creative Solutions
                        </a>
                    </div>
                </div>
                
                <a href="{{ route('registration') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('registration*') ? 'text-blue-300' : '' }}">
                    Registration
                </a>
                
                <a href="{{ route('portfolio') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('portfolio') ? 'text-blue-300' : '' }}">
                    Portfolio
                </a>
                
                <a href="{{ route('shop') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('shop') ? 'text-blue-300' : '' }}">
                    Shop
                </a>
                
                {{-- Results: same collapsible pattern as Services. --}}
                @unless (App\Support\PublicResults::isEmpty())
                    <div>
                        <button id="mobile-results-toggle" data-nav-link
                                class="w-full text-left text-white hover:text-blue-300 font-medium transition flex items-center justify-between {{ request()->routeIs('hall-of-fame') || request()->routeIs('archive') || request()->routeIs('events.ranking') ? 'text-blue-300' : '' }}">
                            Results
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                        <div id="mobile-results-submenu" class="hidden pl-4 mt-2 space-y-2">
                            @foreach (App\Support\PublicResults::live() as $liveTournament)
                                <a href="{{ route('events.ranking', $liveTournament->event->slug) }}" data-nav-link
                                   class="flex items-start gap-2 text-gray-200 hover:text-blue-300 transition">
                                    <span class="relative flex w-2 h-2 mt-1.5 shrink-0" aria-hidden="true">
                                        <span class="absolute inline-flex w-full h-full rounded-full bg-red-400 opacity-75 animate-ping"></span>
                                        <span class="relative inline-flex w-2 h-2 rounded-full bg-red-500"></span>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-xs font-bold uppercase tracking-wide text-red-400">Live</span>
                                        <span class="block leading-snug">{{ $liveTournament->event->title }}</span>
                                    </span>
                                </a>
                            @endforeach

                            @if (App\Support\PublicResults::hasHallOfFame())
                                <a href="{{ route('hall-of-fame') }}" data-nav-link
                                   class="block text-gray-200 hover:text-blue-300 transition {{ request()->routeIs('hall-of-fame') ? 'text-blue-300' : '' }}">
                                    Hall of Fame
                                </a>
                            @endif

                            @if (App\Support\PublicResults::hasArchive())
                                <a href="{{ route('archive') }}" data-nav-link
                                   class="block text-gray-200 hover:text-blue-300 transition {{ request()->routeIs('archive') ? 'text-blue-300' : '' }}">
                                    Archive
                                </a>
                            @endif
                        </div>
                    </div>
                @endunless

                {{-- Games: one page, so one link and no submenu. --}}
                @unless (App\Support\Games\PublicGames::isEmpty())
                    <a href="{{ route('games') }}" data-nav-link
                       class="text-white hover:text-blue-300 font-medium transition flex items-center gap-2 {{ request()->routeIs('games', 'games.*') ? 'text-blue-300' : '' }}">
                        @if (App\Support\Games\PublicGames::anyLive())
                            <span class="relative flex w-2 h-2" aria-hidden="true">
                                <span class="absolute inline-flex w-full h-full rounded-full bg-amber-300 opacity-75 animate-ping"></span>
                                <span class="relative inline-flex w-2 h-2 rounded-full bg-amber-400"></span>
                            </span>
                        @endif

                        Games
                    </a>
                @endunless

                <a href="{{ route('contact') }}" data-nav-link class="text-white hover:text-blue-300 font-medium transition {{ request()->routeIs('contact') ? 'text-blue-300' : '' }}">
                    Contact
                </a>

                @unless (App\Support\Cart::isEmpty())
                    <a href="{{ route('cart') }}" data-nav-link
                       class="inline-flex items-center gap-2 text-white hover:text-blue-300 font-medium transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                        </svg>
                        Basket
                        <span class="inline-flex items-center justify-center min-w-5 h-5 rounded-full bg-blue-600 px-1.5 text-xs font-bold text-white tabular-nums">
                            {{ App\Support\Cart::count() }}
                        </span>
                    </a>
                @endunless
            </div>
        </div>
</header>

@push('scripts')
<script>
// Mobile menu toggle
document.getElementById('mobile-menu-toggle').addEventListener('click', function() {
    const menu = document.getElementById('mobile-menu');
    menu.classList.toggle('hidden');
});

// Mobile services submenu toggle
document.getElementById('mobile-services-toggle').addEventListener('click', function() {
    const submenu = document.getElementById('mobile-services-submenu');
    submenu.classList.toggle('hidden');
});

// Mobile results submenu toggle
(function() {
    const btn = document.getElementById('mobile-results-toggle');
    if (btn) {
        btn.addEventListener('click', function() {
            document.getElementById('mobile-results-submenu').classList.toggle('hidden');
        });
    }
})();

// Change header background on scroll
(function() {
    const mainHeader = document.getElementById('main-header');
    const topHeaderElement = document.getElementById('top-header');
    const heroSection = document.querySelector('.hero-section');
    const headerLogo = document.getElementById('header-logo');

    // Hanya link menu utama yang bertukar warna.
    // Link dalam dropdown Services TIDAK termasuk kerana panelnya berlatar putih,
    // jadi teksnya mesti kekal gelap.
    const navLinks = mainHeader.querySelectorAll('[data-nav-link]');
    const hamburgerSpans = mainHeader.querySelectorAll('#mobile-menu-toggle span');

    const lightLogo = '{{ asset('images/header-logo.png') }}';
    const darkLogo = '{{ asset('images/logo.png') }}';

    // Simpan class asal setiap link supaya warna boleh dipulihkan dengan tepat
    navLinks.forEach(link => {
        link.dataset.baseClass = link.className;
    });

    let isSolid = null;

    function applySolid() {
        // Header fixed, diletakkan tepat di bawah top header
        mainHeader.classList.remove('absolute', 'bg-transparent');
        mainHeader.classList.add('fixed', 'shadow-md');
        mainHeader.style.backgroundColor = 'rgba(255, 255, 255, 0.3)';
        mainHeader.style.backdropFilter = 'blur(10px)';
        mainHeader.style.webkitBackdropFilter = 'blur(10px)';
        mainHeader.style.left = '0';
        mainHeader.style.right = '0';
        mainHeader.style.zIndex = '40';

        headerLogo.src = darkLogo;

        navLinks.forEach(link => {
            link.classList.remove('text-white', 'text-gray-200', 'hover:text-blue-300');
            link.classList.add('text-gray-700', 'hover:text-blue-600');
        });

        hamburgerSpans.forEach(span => {
            span.classList.remove('bg-white');
            span.classList.add('bg-gray-700');
        });
    }

    function applyTransparent() {
        mainHeader.classList.remove('fixed', 'shadow-md');
        mainHeader.classList.add('absolute', 'bg-transparent');
        mainHeader.style.backgroundColor = '';
        mainHeader.style.backdropFilter = '';
        mainHeader.style.webkitBackdropFilter = '';
        mainHeader.style.top = '0';

        headerLogo.src = lightLogo;

        navLinks.forEach(link => {
            link.className = link.dataset.baseClass;
        });

        hamburgerSpans.forEach(span => {
            span.classList.remove('bg-gray-700');
            span.classList.add('bg-white');
        });
    }

    function syncHeader() {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const heroHeight = heroSection ? heroSection.offsetHeight : 300;
        const shouldBeSolid = scrollTop > heroHeight - 100;

        if (shouldBeSolid !== isSolid) {
            shouldBeSolid ? applySolid() : applyTransparent();
            isSolid = shouldBeSolid;
        }

        // Ikut ketinggian sebenar top header supaya tiada celah di antaranya
        if (shouldBeSolid) {
            const offset = topHeaderElement ? topHeaderElement.offsetHeight : 0;
            mainHeader.style.top = offset + 'px';
        }
    }

    window.addEventListener('scroll', syncHeader, { passive: true });
    window.addEventListener('resize', syncHeader);
    syncHeader();
})();
</script>
@endpush

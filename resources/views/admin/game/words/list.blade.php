@extends('layouts.admin')

@section('title', 'Word List')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.words.index') }}" class="hover:text-gray-700 transition">Words</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">Word List</span>
@endsection

@section('content')
    @php
        use App\Games\Words\WordsRules;
        use App\Models\WordChange;
        use App\Support\Words\WordList;

        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $hint = 'text-xs text-gray-500 mt-1.5 max-w-xl';
        $file = 'block w-full max-w-xl text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer';
        $primary = 'inline-flex items-center rounded-lg border border-blue-600 bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm';
        $quiet = 'inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition';
        $name = WordsRules::LANGUAGES[$language];
    @endphp

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <x-admin.page-card
        title="Word List"
        description="The words that may be played in Smart Words, in each language. Used by every game: against the computer, Open Play and tournaments."
        :back="route('admin.games.words.index')">

        @if ($errors->any())
            <div role="alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-5">
                <p class="text-sm font-bold text-red-900 mb-1">Nothing was changed</p>
                <ul class="text-sm text-red-800 space-y-0.5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- One language at a time. --}}
        <div class="flex flex-wrap gap-2 mb-5" role="tablist" aria-label="Language">
            @foreach (WordsRules::LANGUAGES as $key => $label)
                <a href="{{ route('admin.games.words.list', ['language' => $key]) }}" role="tab" aria-selected="{{ $key === $language ? 'true' : 'false' }}"
                   class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition {{ $key === $language ? 'bg-blue-600 text-white' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
                    {{ $label }}
                    <span class="text-xs font-medium {{ $key === $language ? 'text-blue-100' : 'text-gray-500' }}">{{ number_format(WordList::count($key)) }}</span>
                </a>
            @endforeach
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm mb-6">
            <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Can Be Played</p>
                <p class="text-2xl font-bold text-gray-900 mt-1 tabular-nums">{{ number_format($playable) }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">In The Loaded List</p>
                <p class="text-2xl font-bold text-gray-900 mt-1 tabular-nums">{{ number_format($base) }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Added By Staff</p>
                <p class="text-2xl font-bold text-green-700 mt-1 tabular-nums">{{ number_format($added) }}</p>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Blocked By Staff</p>
                <p class="text-2xl font-bold text-red-700 mt-1 tabular-nums">{{ number_format($blocked) }}</p>
            </div>
        </div>

        @if ($base === 0)
            <div role="note" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 mb-6 text-sm text-amber-800">
                The {{ $name }} list is empty. No {{ $name }} game can be played until a list is loaded below.
            </div>
        @endif

        <x-admin.panel title="Check A Word" icon="search">
            <x-admin.field-row label="Word" help="See whether a word can be played, and what its letters are worth." for="check-word">
                <form action="{{ route('admin.games.words.list') }}" method="GET" class="flex flex-wrap gap-3 max-w-xl">
                    <input type="hidden" name="language" value="{{ $language }}">
                    <input type="text" id="check-word" name="word" value="{{ $check['asked'] ?? '' }}" maxlength="40" autocomplete="off" spellcheck="false"
                           class="{{ $input }} flex-1 min-w-40 uppercase" placeholder="e.g. {{ $language === 'ms' ? 'SEKOLAH' : 'SCHOOL' }}">
                    <button type="submit" class="{{ $quiet }}">Check</button>
                </form>

                @if ($check)
                    <div class="mt-3 max-w-xl rounded-lg border px-4 py-3 text-sm {{ $check['playable'] ? 'border-green-200 bg-green-50 text-green-900' : 'border-red-200 bg-red-50 text-red-900' }}" role="status">
                        @if ($check['word'] === '')
                            <p><b>{{ $check['asked'] }}</b> cannot be a word on the board: a word is {{ WordList::SHORTEST }} to {{ WordList::LONGEST }} letters, A to Z only.</p>
                        @elseif ($check['playable'])
                            <p><b>{{ $check['word'] }}</b> can be played. Its letters are worth {{ $check['worth'] }} before any bonus square.
                                {{ $check['change']?->change === WordChange::ADDED ? 'Staff added it.' : 'It is in the loaded list.' }}</p>
                        @else
                            <p><b>{{ $check['word'] }}</b> cannot be played.
                                {{ $check['change']?->change === WordChange::BLOCKED ? 'Staff blocked it.' : 'It is not in the list.' }}</p>
                        @endif
                    </div>
                @endif
            </x-admin.field-row>
        </x-admin.panel>

        @if ($canChange)
            <x-admin.panel title="Add Or Block A Word" icon="pencil">
                <form action="{{ route('admin.games.words.list.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="language" value="{{ $language }}">

                    <x-admin.field-row label="Word" help="Letters A to Z only, {{ WordList::SHORTEST }} to {{ WordList::LONGEST }} of them." for="word" :required="true">
                        <input type="text" id="word" name="word" required maxlength="40" value="{{ old('word', $check && ! $check['playable'] ? $check['word'] : '') }}"
                               autocomplete="off" spellcheck="false" class="{{ $input }} max-w-md uppercase">
                    </x-admin.field-row>

                    <x-admin.field-row label="What To Do" help="A change takes effect at once, in games already being played too.">
                        <div class="space-y-2 md:pt-2">
                            <label class="flex items-start gap-2.5 text-sm text-gray-800 cursor-pointer select-none">
                                <input type="radio" name="change" value="{{ WordChange::ADDED }}" class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500" @checked(old('change', WordChange::ADDED) === WordChange::ADDED)>
                                <span>Add it <span class="text-gray-500">· a word the list lacks, such as a local word</span></span>
                            </label>
                            <label class="flex items-start gap-2.5 text-sm text-gray-800 cursor-pointer select-none">
                                <input type="radio" name="change" value="{{ WordChange::BLOCKED }}" class="mt-0.5 border-gray-300 text-blue-600 focus:ring-blue-500" @checked(old('change') === WordChange::BLOCKED)>
                                <span>Block it <span class="text-gray-500">· a word that should not be on a board at an event</span></span>
                            </label>
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Note" help="Optional. Why, for whoever looks at this list later." for="note">
                        <input type="text" id="note" name="note" maxlength="160" value="{{ old('note') }}" class="{{ $input }}">
                    </x-admin.field-row>

                    <div class="flex justify-end px-5 py-4 border-t border-gray-100">
                        <button type="submit" class="{{ $primary }}">Save The Change</button>
                    </div>
                </form>
            </x-admin.panel>

            <x-admin.panel title="Load A List From A File" icon="database">
                <form action="{{ route('admin.games.words.list.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="language" value="{{ $language }}">

                    <x-admin.field-row label="File" help="A text file with one word on each line, for {{ $name }}." for="file" :required="true">
                        <input type="file" id="file" name="file" required accept=".txt,.csv,text/plain,text/csv" class="{{ $file }}">
                        <p class="{{ $hint }}">.txt or .csv, up to 8 MB. From Excel, put the words in the first column and save as CSV. Words with a hyphen, a digit or more than {{ WordList::LONGEST }} letters are left out, and so are names that begin with a capital.</p>
                    </x-admin.field-row>

                    <x-admin.field-row label="Words Already Loaded" help="What staff added and blocked is kept either way.">
                        <input type="hidden" name="replace" value="0">
                        <label class="inline-flex items-center gap-2.5 text-sm text-gray-800 cursor-pointer select-none md:pt-2">
                            <input type="checkbox" name="replace" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            Take the {{ number_format($base) }} loaded words out first, so the list is only what this file holds
                        </label>
                    </x-admin.field-row>

                    <div class="flex justify-end px-5 py-4 border-t border-gray-100">
                        <button type="submit" class="{{ $primary }}">Load The File</button>
                    </div>
                </form>
            </x-admin.panel>
        @endif

        <x-admin.panel title="Changes Made By Staff" icon="clipboard">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Word</th>
                            <th class="px-5 py-3 text-left font-semibold">Change</th>
                            <th class="px-5 py-3 text-left font-semibold">Note</th>
                            <th class="px-5 py-3 text-left font-semibold">By</th>
                            <th class="px-5 py-3 text-left font-semibold">When</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($changes as $change)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 font-semibold text-gray-900 tracking-wide">{{ $change->word }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $change->change === WordChange::ADDED ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                        {{ WordChange::NAMES[$change->change] ?? $change->change }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-700">{{ $change->note ?: '—' }}</td>
                                <td class="px-5 py-3 text-gray-700">{{ $change->user?->name ?? '—' }}</td>
                                <td class="px-5 py-3 text-gray-500 whitespace-nowrap">{{ $change->updated_at?->format('j M Y, g:i A') }}</td>
                                <td class="px-5 py-3 text-right">
                                    @if ($canChange)
                                        <form action="{{ route('admin.games.words.list.destroy', $change) }}" method="POST"
                                              onsubmit="return confirm('Take back the change to {{ $change->word }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Take Back</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-gray-500">No word has been added or blocked in {{ $name }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($changes->hasPages())
                <div class="px-5 py-4 border-t border-gray-200">{{ $changes->links() }}</div>
            @endif
        </x-admin.panel>
    </x-admin.page-card>
@endsection

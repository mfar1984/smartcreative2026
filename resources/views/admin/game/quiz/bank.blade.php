@extends('layouts.admin')

@section('title', $set->name)

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 transition">Dashboard</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.quiz.index') }}" class="hover:text-gray-700 transition">Quiz</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <a href="{{ route('admin.games.quiz.sets.index') }}" class="hover:text-gray-700 transition">Question Bank</a>
    <span class="mx-1.5 text-gray-300">/</span>
    <span class="font-semibold text-gray-700">{{ Str::limit($set->name, 40) }}</span>
@endsection

@section('content')
    @php
        use App\Models\QuizQuestion;

        $input = 'w-full rounded-lg border border-gray-300 px-3.5 py-2.5 text-sm text-gray-900 focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/40 transition';
        $hint = 'text-xs text-gray-500 mt-1.5 max-w-xl';
        $file = 'block w-full max-w-xl text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-700 file:cursor-pointer';
        $chip = 'inline-flex cursor-pointer select-none items-center rounded-full border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:border-blue-400 has-[:checked]:border-blue-600 has-[:checked]:bg-blue-50 has-[:checked]:text-blue-800 transition';
        $primary = 'inline-flex items-center gap-2 rounded-lg border border-blue-600 bg-blue-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 transition shadow-sm';
        $quiet = 'inline-flex items-center rounded-lg border border-gray-300 bg-white px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition';

        // The four answers carry the same colours as on the big screen and the phones.
        $marks = ['bg-amber-400 text-gray-900', 'bg-blue-600 text-white', 'bg-fuchsia-700 text-white', 'bg-emerald-400 text-gray-900'];

        $answers = old('answers', $editing->answers ?? ['', '', '', '']);
        $correct = (int) old('correct', $editing->correct ?? 0);
        $seconds = (int) old('seconds', $editing->seconds ?? 20);
        $points = old('points', $editing->points ?? 'standard');
        $number = $editing->exists ? $questions->search(fn ($one) => $one->is($editing)) + 1 : null;
    @endphp

    @include('admin.game.partials.switch-notice')

    @if (session('status'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <x-admin.page-card
        :title="$set->name"
        :description="$questions->count() . ' ' . Str::plural('question', $questions->count()) . '. A session plays its own copy, taken when its lobby opens.'"
        :back="route('admin.games.quiz.sets.index')">

        @if ($errors->any())
            <div role="alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-5">
                <p class="text-sm font-bold text-red-900 mb-1">Nothing was saved</p>
                <ul class="text-sm text-red-800 space-y-0.5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-admin.panel title="Questions" icon="clipboard" :flush="true">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold w-12">No.</th>
                            <th class="px-5 py-3 text-left font-semibold">Question</th>
                            <th class="px-5 py-3 text-left font-semibold">Correct Answer</th>
                            <th class="px-5 py-3 text-left font-semibold">Time</th>
                            <th class="px-5 py-3 text-left font-semibold">Points</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($questions as $index => $question)
                            <tr @class(['hover:bg-gray-50', 'bg-blue-50/60' => $editing->exists && $question->is($editing)])>
                                <td class="px-5 py-3 text-gray-500 tabular-nums">{{ $index + 1 }}</td>
                                <td class="px-5 py-3">
                                    @if ($canUpdate)
                                        <a href="{{ route('admin.games.quiz.sets.show', [$set, 'question' => $question->id]) }}#editor" class="font-semibold text-blue-700 hover:underline">{{ $question->text }}</a>
                                    @else
                                        <span class="font-semibold text-gray-900">{{ $question->text }}</span>
                                    @endif
                                    @if ($question->image_path)
                                        <span class="ml-1.5 inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">Picture</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-gray-700">
                                    <span class="inline-flex h-5 w-5 items-center justify-center rounded text-xs font-bold {{ $marks[$question->correct] ?? '' }}">{{ QuizQuestion::LETTERS[$question->correct] ?? '' }}</span>
                                    {{ $question->correctAnswer() }}
                                </td>
                                <td class="px-5 py-3 text-gray-700 tabular-nums">{{ $question->seconds }} s</td>
                                <td class="px-5 py-3 text-gray-700">{{ QuizQuestion::POINT_NAMES[$question->points] ?? $question->points }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-gray-500">No question yet. Add the first one below.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.panel>

        @if ($canUpdate)
            <form id="editor" method="POST" enctype="multipart/form-data"
                  action="{{ $editing->exists ? route('admin.games.quiz.sets.questions.update', [$set, $editing]) : route('admin.games.quiz.sets.questions.store', $set) }}">
                @csrf
                @if ($editing->exists) @method('PUT') @endif

                <x-admin.panel :title="$editing->exists ? 'Edit Question ' . $number : 'Add A Question'" icon="pencil">
                    <x-admin.field-row label="Question" help="Shown large on the big screen. Up to 300 letters." for="text" :required="true">
                        <textarea id="text" name="text" rows="2" required maxlength="300" class="{{ $input }}" placeholder="e.g. Which is the largest state in Malaysia?">{{ old('text', $editing->text) }}</textarea>
                    </x-admin.field-row>

                    <x-admin.field-row label="Picture" help="Optional. Shown beside the question on the big screen." for="image">
                        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" class="{{ $file }}">
                        <p class="{{ $hint }}">JPG, PNG or WebP, up to 2 MB.</p>

                        @if ($editing->image_path)
                            <div class="flex items-center gap-3 mt-3">
                                <img src="{{ $editing->imageUrl() }}" alt="" class="h-16 rounded-lg border border-gray-200">
                                <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer select-none">
                                    <input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                    Take this picture away
                                </label>
                            </div>
                        @endif
                    </x-admin.field-row>

                    <x-admin.field-row label="Answers" help="Four answers. Mark the one that is right." :required="true">
                        <div class="space-y-2.5 max-w-3xl">
                            @foreach (QuizQuestion::LETTERS as $index => $letter)
                                <div class="flex items-center gap-3">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-sm font-bold {{ $marks[$index] }}" aria-hidden="true">{{ $letter }}</span>
                                    <input type="text" name="answers[{{ $index }}]" required maxlength="80" value="{{ $answers[$index] ?? '' }}" class="{{ $input }}" aria-label="Answer {{ $letter }}">
                                    <label class="inline-flex shrink-0 items-center gap-2 text-sm text-gray-700 cursor-pointer select-none">
                                        <input type="radio" name="correct" value="{{ $index }}" @checked($correct === $index) class="border-gray-300 text-blue-600 focus:ring-blue-500">
                                        Correct
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Time To Answer" help="The clock starts when the question opens on every phone.">
                        <div class="flex flex-wrap gap-2 md:pt-1">
                            @foreach (QuizQuestion::TIMES as $time)
                                <label class="{{ $chip }}">
                                    <input type="radio" name="seconds" value="{{ $time }}" class="sr-only" @checked($seconds === $time)>
                                    {{ $time }} seconds
                                </label>
                            @endforeach
                        </div>
                    </x-admin.field-row>

                    <x-admin.field-row label="Points" help="A correct answer earns all of them at once, falling to half as the time runs out.">
                        <div class="flex flex-wrap gap-2 md:pt-1">
                            @foreach (QuizQuestion::POINT_NAMES as $key => $name)
                                <label class="{{ $chip }}">
                                    <input type="radio" name="points" value="{{ $key }}" class="sr-only" @checked($points === $key)>
                                    {{ $name }}
                                </label>
                            @endforeach
                        </div>
                    </x-admin.field-row>
                </x-admin.panel>

                <div class="flex flex-wrap items-center justify-end gap-3 mt-6 mb-6">
                    @if ($editing->exists)
                        <button type="submit" form="delete-question" class="mr-auto inline-flex items-center rounded-lg border border-red-200 bg-white px-5 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 transition"
                                onclick="return confirm('Delete this question?')">Delete</button>
                        <a href="{{ route('admin.games.quiz.sets.show', $set) }}#editor" class="{{ $quiet }}">Add Another Instead</a>
                    @endif

                    <button type="submit" class="{{ $primary }}">
                        <x-admin.icon name="check" class="w-4 h-4" />
                        {{ $editing->exists ? 'Save Question' : 'Add Question' }}
                    </button>
                </div>
            </form>

            @if ($editing->exists)
                <form id="delete-question" action="{{ route('admin.games.quiz.sets.questions.destroy', [$set, $editing]) }}" method="POST" class="hidden">
                    @csrf
                    @method('DELETE')
                </form>
            @endif

            <x-admin.panel title="Import From Excel" icon="archive">
                <form action="{{ route('admin.games.quiz.sets.import', $set) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <x-admin.field-row label="File" help="In Excel: File, Save As, CSV. One question a row." for="file">
                        <div class="flex flex-wrap items-center gap-3">
                            <input type="file" id="file" name="file" required accept=".csv,text/csv" class="{{ $file }}">
                            <button type="submit" class="{{ $quiet }}">Import</button>
                        </div>
                        <p class="{{ $hint }}">
                            Columns, in this order: Question, A, B, C, D, Correct (A to D), then optionally Seconds (10, 20, 30 or 60) and
                            Points (standard, double or none). A first row of headings is skipped. The rows are added after the questions already here.
                        </p>
                    </x-admin.field-row>
                </form>
            </x-admin.panel>

            <x-admin.panel title="The Set" icon="sliders">
                <form action="{{ route('admin.games.quiz.sets.update', $set) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <x-admin.field-row label="Name" help="Staff see this when they choose the questions for a session." for="set-name" :required="true">
                        <div class="flex flex-wrap items-center gap-3">
                            <input type="text" id="set-name" name="name" required maxlength="120" value="{{ $set->name }}" class="{{ $input }} max-w-md">
                            <button type="submit" class="{{ $quiet }}">Rename</button>
                        </div>
                    </x-admin.field-row>
                </form>

                @if ($canDelete)
                    <form action="{{ route('admin.games.quiz.sets.destroy', $set) }}" method="POST"
                          onsubmit="return confirm('Delete this set and all its questions? Quizzes already opened keep their own copy.')">
                        @csrf
                        @method('DELETE')
                        <x-admin.field-row label="Delete" help="The set and every question in it.">
                            <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-white px-5 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 transition">Delete This Set</button>
                        </x-admin.field-row>
                    </form>
                @endif
            </x-admin.panel>
        @endif
    </x-admin.page-card>
@endsection

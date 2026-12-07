{{--
    What the last request has to say: one green line for something done, one
    red block for something refused that does not belong beside a field.

    $beside names the fields whose errors are drawn next to their own inputs,
    so they are not said twice.
--}}
@php
    $elsewhere = collect($errors->getMessages())->except($beside ?? [])->flatten();
@endphp

@if (session('status'))
    <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 mb-5">
        <p class="text-sm text-green-800">{{ session('status') }}</p>
    </div>
@endif

@if ($elsewhere->isNotEmpty())
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 mb-5">
        @foreach ($elsewhere as $message)
            <p class="text-sm text-red-800">{{ $message }}</p>
        @endforeach
    </div>
@endif

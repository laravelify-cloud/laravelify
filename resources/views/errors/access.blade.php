{{-- A page the signed-in account may not open. --}}
@component('layouts.guest', ['title' => 'No access'])
    <div class="grid justify-items-center gap-4 text-center">
        <span class="stat-icon size-12"><x-menu-icon name="lock" class="size-6" /></span>
        <div>
            <h1 class="text-[19px] font-semibold">This is not part of your access</h1>
            <p class="mt-1.5 text-[13.5px] text-muted">{{ $message }}</p>
        </div>
        <div class="flex flex-wrap justify-center gap-2">
            <button class="btn" type="button" onclick="history.back()">Go back</button>
            <a class="btn btn-primary" href="{{ route('dashboard') }}">Open the dashboard</a>
        </div>
    </div>
@endcomponent

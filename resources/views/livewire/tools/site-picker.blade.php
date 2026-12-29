<div class="flex flex-col gap-6">
    <x-page-header :title="\App\Livewire\Tools\SitePicker::TOOLS[$tool]" :summary="$tool === 'database' ? 'Choose one of your databases.' : 'Choose one of your websites.'" />

    <section class="layer-card-body is-flush">
        <table class="table">
            <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="pick-{{ md5($row['url']) }}">
                        <td>
                            <a class="flex items-center gap-2.5 font-medium hover:text-accent" href="{{ $row['url'] }}" wire:navigate>
                                <span class="stat-icon size-7"><x-menu-icon name="{{ $tool }}" class="size-4" /></span>
                                {{ $row['name'] }}
                            </a>
                        </td>
                        <td class="text-right text-muted">{{ $row['detail'] }}</td>
                    </tr>
                @empty
                    <tr><td class="table-empty">Your access does not include this for any website. Ask the owner of the panel.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>

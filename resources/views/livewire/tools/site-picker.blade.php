<div class="flex flex-col gap-6">
    <x-page-header :title="\App\Livewire\Tools\SitePicker::TOOLS[$tool]" summary="Choose one of your websites." />

    <section class="layer-card-body is-flush">
        <table class="table">
            <tbody>
                @forelse ($websites as $row)
                    <tr wire:key="pick-{{ $row['website']->id }}">
                        <td>
                            <a class="flex items-center gap-2.5 font-medium hover:text-accent" href="{{ $row['url'] }}" wire:navigate>
                                <span class="stat-icon size-7"><x-menu-icon name="{{ $tool }}" class="size-4" /></span>
                                {{ $row['website']->name }}
                            </a>
                        </td>
                        <td class="text-right text-muted">{{ $tool === 'database' ? $row['website']->db_name : $row['website']->group?->name }}</td>
                    </tr>
                @empty
                    <tr><td class="table-empty">Your access does not include this for any website. Ask the owner of the panel.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>

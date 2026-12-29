<?php

namespace Tests\Feature;

use App\Livewire\Websites\Files;
use App\Models\PanelTask;
use App\Models\TrashItem;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Someone who was given only the folder public/uploads of a website.
 */
class FolderAccessTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Website $website;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->root = (string) realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'folders-'.uniqid();

        foreach (['.env' => 'SECRET', 'public/index.php' => 'INDEX', 'public/uploads/photo.txt' => 'PHOTO', 'public/uploads/old/a.txt' => 'A', 'public/uploads-private/b.txt' => 'PRIVATE', 'storage/log.txt' => 'LOG'] as $path => $content) {
            File::ensureDirectoryExists(dirname($this->root.'/'.$path));
            File::put($this->root.'/'.$path, $content);
        }

        $this->website = Website::factory()->create(['deploy_path' => $this->root]);
        $this->member = User::factory()->member([
            'websites' => [$this->website->id => 'write'],
            'sections' => ['files' => 'write'],
            'folders' => [$this->website->id => ['public/uploads']],
        ])->create();
        $this->actingAs($this->member);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_only_the_way_to_the_folder_and_what_is_in_it_is_listed(): void
    {
        $names = fn (string $folder): array => array_column(Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])->call('openDirectory', $folder)->get('entries'), 'name');

        $this->assertSame(['public'], $names(''));
        $this->assertSame(['uploads'], $names('public'));
        $this->assertSame(['old', 'photo.txt'], $names('public/uploads'));
        $this->assertSame(['public'], $names('storage'), 'It stays where it was.');
        $this->assertSame(['public'], $names('public/uploads/../../storage'));
    }

    public function test_files_in_the_folder_can_be_changed(): void
    {
        Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])
            ->call('openDirectory', 'public/uploads')
            ->call('openFile', 'public/uploads/photo.txt')
            ->assertSet('openContent', 'PHOTO')
            ->set('openContent', 'NEW')
            ->call('saveFile')
            ->call('renameEntry', 'public/uploads/photo.txt', 'image.txt');

        $this->assertSame('NEW', File::get($this->root.'/public/uploads/image.txt'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedFiles(): array
    {
        return [
            'environment file' => ['.env'],
            'next to the folder' => ['public/index.php'],
            'folder with the same beginning' => ['public/uploads-private/b.txt'],
            'way out of the folder' => ['public/uploads/../../.env'],
        ];
    }

    #[DataProvider('closedFiles')]
    public function test_other_files_cannot_be_opened_or_downloaded(string $path): void
    {
        Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])
            ->call('openFile', $path)->assertSet('openContent', '')->assertSet('openPath', '')
            ->set('openPath', $path)->assertSet('openContent', '');

        $this->get(route('websites.files.download', [$this->website, 'path' => $path]))->assertNotFound();
    }

    public function test_the_folder_and_the_whole_website_download_only_as_allowed(): void
    {
        $this->get(route('websites.files.download', [$this->website, 'path' => 'public/uploads/photo.txt']))->assertOk();
        $this->get(route('websites.files.download', $this->website))->assertNotFound();
        $this->get(route('websites.files.download', [$this->website, 'path' => 'public']))->assertNotFound();

        Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])->call('prepareDownload', '')->call('prepareDownload', 'public');
        $this->assertSame(0, PanelTask::query()->count());

        $task = PanelTask::query()->create(['kind' => 'files.download', 'scope' => 'files:website:'.$this->website->id, 'label' => 'Zip', 'status' => PanelTask::SUCCESS, 'payload' => ['relatives' => ['storage']]]);
        $this->get(route('tasks.download', $task))->assertForbidden();
    }

    public function test_nothing_is_made_moved_or_deleted_outside_the_folder(): void
    {
        $before = File::allFiles($this->root, true);

        $page = Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])
            ->call('openDirectory', 'public')
            ->set('fileName', 'new.php')->call('createFile')
            ->set('folderName', 'new')->call('createFolder')
            ->call('renameEntry', 'public/uploads', 'renamed')
            ->call('renameEntry', 'public/index.php', 'renamed.php')
            ->call('deleteEntries', ['public/uploads', 'public/index.php'])
            ->call('duplicateEntry', 'public/uploads')
            ->call('compressEntries', ['public/uploads'])
            ->call('openDirectory', 'public/uploads')
            ->call('transferEntries', ['public/uploads/photo.txt'], 'storage', 'move')
            ->call('transferEntries', ['public/uploads/photo.txt'], 'public', 'copy');

        $this->assertEquals($before, File::allFiles($this->root, true));
        $this->assertDirectoryDoesNotExist($this->root.'/public/new');
        $this->assertSame(0, PanelTask::query()->count());
        $page->set('entries', [])->assertForbidden();
    }

    public function test_the_trash_shows_only_files_of_the_folder(): void
    {
        $scope = 'files:website:'.$this->website->id;
        TrashItem::factory()->create(['scope' => $scope, 'original_path' => 'storage/hidden.txt', 'name' => 'hidden.txt']);
        TrashItem::factory()->create(['scope' => $scope, 'original_path' => 'public/uploads/mine.txt', 'name' => 'mine.txt']);

        Livewire::withoutLazyLoading()->test(Files::class, ['website' => $this->website])
            ->call('openTrash')->assertSee('mine.txt')->assertDontSee('hidden.txt');
    }
}

<?php

namespace Tests\Feature\Games;

use App\Models\Game;
use App\Models\GamePuzzlePicture;
use App\Support\Games\Puzzle\PictureStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The library of pictures the puzzle game cuts up: who may upload one, what is
 * kept of it, and when it may be taken away again.
 */
class PuzzlePicturesTest extends GamesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** A picture with something in every corner of it, as a JPEG on disk. */
    private function busyPicture(int $width = 1200, int $height = 1800, string $name = 'poster.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        mt_srand($width * 31 + $height);

        for ($n = 0; $n < 900; $n++) {
            imagefilledellipse(
                $image,
                mt_rand(0, $width),
                mt_rand(0, $height),
                mt_rand(20, 160),
                mt_rand(20, 160),
                imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)),
            );
        }

        $path = tempnam(sys_get_temp_dir(), 'pz') . '.jpg';
        imagejpeg($image, $path, 88);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    private function upload(UploadedFile $file, array $overrides = [])
    {
        return $this->post(route('admin.games.pictures.store'), $overrides + [
            'name' => 'Expo Poster',
            'picture' => $file,
            'rights' => '1',
        ]);
    }

    private function puzzle(): Game
    {
        return Game::where('slug', 'puzzle')->firstOrFail();
    }

    public function test_the_puzzle_ships_ready_to_be_chosen(): void
    {
        $this->assertTrue($this->puzzle()->is_active);
        $this->assertSame('Smart Puzzle', $this->puzzle()->name);
    }

    public function test_an_uploaded_picture_is_shrunk_saved_again_and_listed(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->upload($this->busyPicture(2400, 3600))
            ->assertRedirect(route('admin.games.pictures.index'))
            ->assertSessionHasNoErrors();

        $picture = GamePuzzlePicture::sole();

        $this->assertSame('Expo Poster', $picture->name);
        $this->assertSame(1067, $picture->width);
        $this->assertSame(1600, $picture->height);
        $this->assertSame($admin->id, $picture->rights_confirmed_by);
        $this->assertSame($admin->id, $picture->created_by);
        $this->assertNull($picture->flat_from);
        $this->assertFalse($picture->isRetired());

        $this->assertMatchesRegularExpression('#^games/puzzle/[a-f0-9]{40}\.(webp|jpg)$#', $picture->path);
        Storage::disk('public')->assertExists($picture->path);
        Storage::disk('public')->assertExists($picture->thumb_path);
        $this->assertSame($picture->bytes, Storage::disk('public')->size($picture->path));

        // What is kept is a picture of the size it says it is.
        $size = getimagesizefromstring(Storage::disk('public')->get($picture->path));
        $this->assertSame([1067, 1600], [$size[0], $size[1]]);

        $this->get(route('admin.games.pictures.index'))
            ->assertOk()
            ->assertSee('Expo Poster')
            ->assertSee('1067 × 1600');
    }

    public function test_the_same_picture_is_not_stored_twice(): void
    {
        $this->actingAs($this->superAdmin());

        $this->upload($this->busyPicture())->assertSessionHasNoErrors();
        $this->upload($this->busyPicture(), ['name' => 'The Same Again'])->assertSessionHasErrors('picture');

        $this->assertSame(1, GamePuzzlePicture::count());
    }

    public function test_a_picture_is_not_stored_without_the_confirmation_of_rights(): void
    {
        $this->actingAs($this->superAdmin());

        $this->upload($this->busyPicture(), ['rights' => ''])->assertSessionHasErrors('rights');

        $this->assertSame(0, GamePuzzlePicture::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_file_that_is_not_a_picture_is_refused_whatever_it_is_called(): void
    {
        $this->actingAs($this->superAdmin());

        $path = tempnam(sys_get_temp_dir(), 'pz');
        file_put_contents($path, '<?php echo "not a picture";');

        $this->upload(new UploadedFile($path, 'poster.jpg', 'image/jpeg', null, true))
            ->assertSessionHasErrors('picture');

        $this->assertSame(0, GamePuzzlePicture::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_picture_too_small_to_cut_up_is_refused(): void
    {
        $this->actingAs($this->superAdmin());

        $this->upload($this->busyPicture(400, 600))->assertSessionHasErrors('picture');

        $this->assertSame(0, GamePuzzlePicture::count());
    }

    public function test_a_small_picture_is_kept_as_it_is_with_a_warning(): void
    {
        $this->actingAs($this->superAdmin());

        $this->upload($this->busyPicture(640, 480))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'small picture'));

        $picture = GamePuzzlePicture::sole();

        // Never made larger than it was: that adds bytes and no detail.
        $this->assertSame([640, 480], [$picture->width, $picture->height]);
        $this->assertTrue($picture->isSmall());

        $this->get(route('admin.games.pictures.index'))->assertSee('Small picture.');
    }

    public function test_a_plain_picture_is_kept_with_a_warning(): void
    {
        $this->actingAs($this->superAdmin());

        // One flat colour from edge to edge.
        $this->upload(UploadedFile::fake()->image('plain.png', 1000, 1500))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'plain'));

        $this->assertSame(12, GamePuzzlePicture::sole()->flat_from);

        $this->get(route('admin.games.pictures.index'))->assertSee('Large plain areas');
    }

    public function test_a_picture_can_be_renamed_retired_and_brought_back(): void
    {
        $this->actingAs($this->superAdmin());
        $this->upload($this->busyPicture());

        $picture = GamePuzzlePicture::sole();

        $this->patch(route('admin.games.pictures.update', $picture), ['name' => 'Expo Poster 2026'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Expo Poster 2026', $picture->refresh()->name);

        $this->post(route('admin.games.pictures.retire', $picture))->assertSessionHasNoErrors();
        $this->assertTrue($picture->refresh()->isRetired());
        $this->assertSame(0, GamePuzzlePicture::query()->available()->count());

        $this->post(route('admin.games.pictures.restore', $picture))->assertSessionHasNoErrors();
        $this->assertFalse($picture->refresh()->isRetired());
    }

    public function test_a_picture_nothing_uses_can_be_deleted_file_and_all(): void
    {
        $this->actingAs($this->superAdmin());
        $this->upload($this->busyPicture());

        $picture = GamePuzzlePicture::sole();

        $this->delete(route('admin.games.pictures.destroy', $picture))->assertSessionHasNoErrors();

        $this->assertSame(0, GamePuzzlePicture::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_picture_a_challenge_has_chosen_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin = $this->superAdmin());
        $this->upload($this->busyPicture());

        $picture = GamePuzzlePicture::sole();
        $puzzle = $this->puzzle();
        $puzzle->update(['is_active' => true]);

        $this->draft([
            'name' => 'Puzzle Night',
            'games' => [$puzzle->id],
            'options' => [$puzzle->id => ['pictures' => [$picture->optionKey()], 'pieces' => '20', 'guide' => 'faint']],
        ]);

        $this->delete(route('admin.games.pictures.destroy', $picture))->assertSessionHasErrors('picture');

        $this->assertSame(1, GamePuzzlePicture::count());
        Storage::disk('public')->assertExists($picture->path);

        $this->get(route('admin.games.pictures.index'))->assertSee('On Puzzle Night.');
    }

    public function test_somebody_who_may_only_look_cannot_change_anything(): void
    {
        $this->actingAs($this->superAdmin());
        $this->upload($this->busyPicture());
        $picture = GamePuzzlePicture::sole();

        // The marshal runs the booth and has nothing to do with pictures.
        $this->actingAs($this->userWithRole('game-marshal'));

        $this->get(route('admin.games.pictures.index'))->assertForbidden();
        $this->upload($this->busyPicture(1300, 1700))->assertForbidden();
        $this->patch(route('admin.games.pictures.update', $picture), ['name' => 'Mine Now'])->assertForbidden();
        $this->post(route('admin.games.pictures.retire', $picture))->assertForbidden();
        $this->delete(route('admin.games.pictures.destroy', $picture))->assertForbidden();

        $this->assertSame('Expo Poster', $picture->refresh()->name);

        // The library has no sidebar item of its own: pictures are uploaded on
        // the challenge form, and the library is reached from the Catalogue.
        $this->assertNotContains('Puzzle Pictures', $this->gamesMenuFor($this->superAdmin()));

        $this->actingAs($this->superAdmin());
        $this->get(route('admin.games.catalogue.index'))->assertSee(route('admin.games.pictures.index'), false);
    }

    public function test_the_store_gives_every_picture_an_address_made_from_what_is_in_it(): void
    {
        $store = app(PictureStore::class);

        $one = $store->store($this->busyPicture(1200, 1800), 'One', null);
        $two = $store->store($this->busyPicture(1300, 1700), 'Two', null);

        $this->assertNotSame($one->path, $two->path);
        $this->assertSame(basename($one->path), $one->fileName());
        $this->assertSame('p' . $one->id, $one->optionKey());
        $this->assertSame($one->id, GamePuzzlePicture::idFromOptionKey('p' . $one->id));
        $this->assertNull(GamePuzzlePicture::idFromOptionKey((string) $one->id));
        $this->assertNull(GamePuzzlePicture::idFromOptionKey('p0'));
    }
}

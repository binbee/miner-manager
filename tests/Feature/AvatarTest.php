<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'MARKER_12345';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * A real JPEG produced by GD.
     */
    private function jpegBytes(int $width = 64, int $height = 48): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));

        ob_start();
        imagejpeg($image);

        return ob_get_clean();
    }

    /**
     * Build an upload from raw bytes, with a client filename and MIME type we choose.
     */
    private function uploadFromBytes(string $clientName, string $bytes, string $clientMimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar-test');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $clientName, $clientMimeType, null, true);
    }

    private function assertNothingStored(User $user): void
    {
        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_php_text_file_renamed_to_jpg_is_rejected_and_nothing_is_stored(): void
    {
        $user = User::factory()->create();
        $phpFile = $this->uploadFromBytes('photo.jpg', '<?php echo "harmless test"; ?>', 'image/jpeg');

        $this->actingAs($user)
            ->post('/profile/avatar', ['avatar' => $phpFile])
            ->assertSessionHasErrors('avatar');

        $this->assertNothingStored($user);
    }

    public function test_real_jpeg_with_appended_marker_is_stored_without_the_marker_under_a_uuid_name(): void
    {
        $user = User::factory()->create();
        $bytesWithMarker = $this->jpegBytes().self::MARKER;

        // Sanity check: the upload really is a valid image that carries the marker.
        $this->assertNotFalse(getimagesizefromstring($bytesWithMarker));
        $this->assertStringContainsString(self::MARKER, $bytesWithMarker);

        $this->actingAs($user)
            ->post('/profile/avatar', [
                'avatar' => $this->uploadFromBytes('holiday-photo.jpg', $bytesWithMarker, 'image/jpeg'),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $avatarPath = $user->fresh()->avatar_path;
        $this->assertMatchesRegularExpression(
            '#^avatars/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$#',
            $avatarPath,
        );
        $this->assertSame([$avatarPath], Storage::disk('local')->allFiles());

        $storedBytes = Storage::disk('local')->get($avatarPath);
        $this->assertStringNotContainsString(self::MARKER, $storedBytes);
        $this->assertStringNotContainsString('holiday-photo', $avatarPath);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($storedBytes)[2]);
    }

    public function test_svg_is_rejected_and_nothing_is_stored(): void
    {
        $user = User::factory()->create();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

        foreach (['avatar.svg' => 'image/svg+xml', 'avatar.jpg' => 'image/jpeg'] as $clientName => $clientMimeType) {
            $this->actingAs($user)
                ->post('/profile/avatar', ['avatar' => $this->uploadFromBytes($clientName, $svg, $clientMimeType)])
                ->assertSessionHasErrors('avatar');
        }

        $this->assertNothingStored($user);
    }

    public function test_file_larger_than_two_megabytes_is_rejected_and_nothing_is_stored(): void
    {
        $user = User::factory()->create();
        $oversizedJpeg = $this->jpegBytes().str_repeat("\0", 2049 * 1024);

        $this->actingAs($user)
            ->post('/profile/avatar', ['avatar' => $this->uploadFromBytes('big.jpg', $oversizedJpeg, 'image/jpeg')])
            ->assertSessionHasErrors('avatar');

        $this->assertNothingStored($user);
    }

    public function test_image_larger_than_4000_pixels_is_rejected_and_nothing_is_stored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profile/avatar', ['avatar' => $this->uploadFromBytes('wide.jpg', $this->jpegBytes(4001, 1), 'image/jpeg')])
            ->assertSessionHasErrors('avatar');

        $this->assertNothingStored($user);
    }

    public function test_avatar_serving_requires_login(): void
    {
        $this->get('/profile/avatar')->assertRedirect('/login');
    }

    public function test_logged_in_user_is_served_their_own_avatar_as_jpeg_with_nosniff(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/profile/avatar', [
            'avatar' => $this->uploadFromBytes('me.jpg', $this->jpegBytes(), 'image/jpeg'),
        ]);

        $response = $this->actingAs($user)->get('/profile/avatar');

        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(Storage::disk('local')->get($user->fresh()->avatar_path), $response->streamedContent());
    }
}

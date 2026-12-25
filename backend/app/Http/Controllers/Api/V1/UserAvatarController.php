<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadUserAvatarRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profile photos: set by an admin on the Users page or by the person on My profile; shown to every signed-in user. */
class UserAvatarController extends Controller
{
    /** Size of the stored square photo, in pixels. */
    private const SIZE = 256;

    /** Pictures at most this much wider than tall (or taller than wide) are cropped to fill the circle. */
    private const FILL_MAX_RATIO = 1.25;

    /** Wider or taller pictures are shrunk so their diagonal uses this share of the circle. */
    private const FIT_MARGIN = 0.92;

    public function show(User $user): StreamedResponse
    {
        abort_if($user->avatar_path === null || ! Storage::disk('local')->exists($user->avatar_path), 404);

        return Storage::disk('local')->response($user->avatar_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * Save the photo as a 256×256 JPEG, replacing any earlier one.
     * Near-square photos fill the circle (cropped from the centre); wide or tall pictures such as
     * logos are shrunk to fit whole inside the round frame, on a white background.
     */
    public function store(UploadUserAvatarRequest $request, User $user): JsonResponse
    {
        $image = @imagecreatefromstring((string) file_get_contents($request->file('photo')->getRealPath()));
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'This photo could not be read. Please try another one.']);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, (int) imagecolorallocate($square, 255, 255, 255)); // transparent parts become white

        if (max($width, $height) / min($width, $height) <= self::FILL_MAX_RATIO) {
            $side = min($width, $height);
            imagecopyresampled(
                $square, $image, 0, 0,
                intdiv($width - $side, 2), intdiv($height - $side, 2),
                self::SIZE, self::SIZE, $side, $side,
            );
        } else {
            // Scale so the picture's corners stay inside the circle shown on screen.
            $scale = self::SIZE * self::FIT_MARGIN / sqrt($width ** 2 + $height ** 2);
            $fitWidth = max(1, (int) round($width * $scale));
            $fitHeight = max(1, (int) round($height * $scale));
            imagecopyresampled(
                $square, $image,
                intdiv(self::SIZE - $fitWidth, 2), intdiv(self::SIZE - $fitHeight, 2), 0, 0,
                $fitWidth, $fitHeight, $width, $height,
            );
        }

        ob_start();
        imagejpeg($square, null, 85);
        $jpeg = (string) ob_get_clean();

        $path = "avatars/user-{$user->id}-".now()->timestamp.'.jpg';
        Storage::disk('local')->put($path, $jpeg);
        $this->deleteFile($user->avatar_path);
        $user->update(['avatar_path' => $path]);

        return response()->json(['data' => new UserResource($user->fresh()->load('roles'))]);
    }

    /** My profile: change your own photo. */
    public function storeOwn(UploadUserAvatarRequest $request): JsonResponse
    {
        return $this->store($request, $request->user());
    }

    /** My profile: remove your own photo. */
    public function destroyOwn(Request $request): JsonResponse
    {
        return $this->destroy($request->user());
    }

    public function destroy(User $user): JsonResponse
    {
        $this->deleteFile($user->avatar_path);
        $user->update(['avatar_path' => null]);

        return response()->json(['data' => new UserResource($user->fresh()->load('roles'))]);
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }
}

<?php

namespace App\Ai\Avatars;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps a generated picture as a small square JPEG. A picture arrives at a
 * megabyte or more; what is stored is about thirty kilobytes, so ten
 * thousand profiles take a few hundred megabytes, not ten gigabytes.
 */
class AvatarStore
{
    public const SIZE = 400;

    /** @return string the stored path on the public disk */
    public function save(User $profile, string $bytes): string
    {
        return $this->put($bytes, 'avatars/auto');
    }

    /** Shrinks a picture to a small square JPEG and keeps it under the given folder. */
    public function put(string $bytes, string $folder): string
    {
        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            throw new AvatarUnavailable('The picture that came back could not be read.');
        }

        // Centre-crop to a square, then shrink.
        $side = min(imagesx($source), imagesy($source));
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled(
            $square, $source, 0, 0,
            intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        ob_start();
        imagejpeg($square, null, 82);
        $jpeg = (string) ob_get_clean();

        $path = $folder.'/'.Str::lower(Str::random(2)).'/'.Str::uuid()->toString().'.jpg';
        Storage::disk('public')->put($path, $jpeg, 'public');

        return $path;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A class photo. Files live on the private disk and are only served to the
 * parents of the children tagged in them, and to the staff of the course.
 */
class GalleryPhoto extends Model
{
    protected $fillable = ['course_id', 'uploaded_by', 'path', 'caption'];

    protected static function booted(): void
    {
        static::deleted(fn (self $photo) => Storage::disk('local')->delete($photo->path));
    }

    public function children()
    {
        return $this->belongsToMany(ChildProfile::class, 'child_gallery_photo');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Save a smaller copy of the upload. Re-drawing the picture also removes
     * hidden details such as the GPS location a phone stores in its photos.
     */
    public static function storeImage(UploadedFile $file): ?string
    {
        $image = @imagecreatefromstring($file->get());
        if (! $image) {
            return null;
        }

        $orientation = function_exists('exif_read_data') ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $image = imagerotate($image, $angle, 0);
        }

        $scale = min(1, 1600 / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));
        $copy = imagecreatetruecolor($width, $height);
        imagefill($copy, 0, 0, imagecolorallocate($copy, 255, 255, 255));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($copy, null, 82);
        $path = 'gallery/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, ob_get_clean());

        return $path;
    }
}

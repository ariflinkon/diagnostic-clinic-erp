<?php

namespace App\Support;

use App\Exceptions\Refused;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Papers and pictures of patients: checked by what they are, encrypted, and never in the public folder. */
final class Files
{
    public const PAPER = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

    public const PICTURE = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** @param array<string, string> $kinds */
    public static function keep(?UploadedFile $file, string $folder, array $kinds = self::PAPER, int $megabytes = 8): string
    {
        $file !== null && $file->isValid() || throw new Refused('ফাইলটি আসেনি। আবার দিন।', 'FILE');
        $file->getSize() <= $megabytes * 1048576 || throw new Refused("ফাইল {$megabytes} MB-র বেশি হতে পারে না।", 'FILE_SIZE');
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        isset($kinds[$type]) || throw new Refused('এই ধরনের ফাইল নেওয়া হয় না। '.strtoupper(implode(', ', $kinds)).' দিন।', 'FILE_TYPE');
        str_starts_with($type, 'image/') && @getimagesize($file->getRealPath()) === false && throw new Refused('ছবিটি পড়া গেল না।', 'FILE_TYPE');

        return self::write((string) $file->get(), $folder, $kinds[$type]);
    }

    public static function write(string $bytes, string $folder, string $ext): string
    {
        $path = 'orgs/'.Tenant::id()."/$folder/".Str::random(40).".$ext";
        Storage::disk(config('clinic.disk'))->put($path, Vault::seal($bytes));

        return $path;
    }

    public static function read(string $path): string
    {
        str_starts_with($path, 'orgs/'.Tenant::id().'/') && ! str_contains($path, '..') || abort(404);

        return Vault::open(Storage::disk(config('clinic.disk'))->get($path) ?? abort(404));
    }

    public static function type(string $path): string
    {
        return array_flip(self::PAPER)[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    public static function drop(?string $path): void
    {
        $path !== null && str_starts_with($path, 'orgs/'.Tenant::id().'/') && Storage::disk(config('clinic.disk'))->delete($path);
    }

    /** For a page or a PDF. */
    public static function inline(?string $path): ?string
    {
        return $path === null ? null : 'data:'.self::type($path).';base64,'.base64_encode(self::read($path));
    }
}

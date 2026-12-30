<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    /** Photos for masters and brand logos: shown to guests, so public. */
    public function photo(Request $r)
    {
        $r->validate(['file' => 'required|image|mimes:jpg,jpeg,png,webp|max:6144']);

        return ['path' => '/media/'.$this->keep($r->file('file'), 'photos')];
    }

    public function media(string $path)
    {
        abort_if(str_contains($path, '..') || ! str_starts_with($path, 'photos/') || ! Storage::exists($path), 404);

        return Storage::response($path, null, ['Cache-Control' => 'public, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Payment proofs, bills and vouchers: staff with the right module only. */
    public function show(Request $r, string $path)
    {
        $need = ['proofs' => ['finance'], 'bills' => ['finance'], 'bookings' => ['operations', 'finance'], 'chat' => ['communication'], 'customer-proofs' => ['finance', 'leads']][explode('/', $path)[0]] ?? null;
        abort_if(! $need || str_contains($path, '..') || ! Storage::exists($path), 404);
        abort_unless(collect($need)->contains(fn ($m) => $r->user()->allowed($m)), 403);

        return Storage::response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600']);
    }
}

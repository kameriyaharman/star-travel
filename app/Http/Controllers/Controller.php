<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

abstract class Controller
{
    protected function guardTrip(Trip $trip): Trip
    {
        abort_if(auth()->user()->ownTripsOnly() && $trip->user_id !== auth()->id(), 403, 'This trip is assigned to another team member.');

        return $trip;
    }

    /** Private storage. Files are only served through FileController. */
    protected function keep(?UploadedFile $file, string $dir): ?string
    {
        return $file?->storeAs($dir.'/'.now()->format('Y-m'), Str::random(24).'.'.($file->extension() ?: 'bin'));
    }

    protected function search(?string $q): ?string
    {
        return $q ? '%'.str_replace(['%', '_'], ['\%', '\_'], trim($q)).'%' : null;
    }
}

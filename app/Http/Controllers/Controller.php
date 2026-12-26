<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** Actions shared with the mobile app answer JSON there and redirect back on the web. */
    protected function done(\Illuminate\Http\Request $request, string $message)
    {
        return $request->is('api/*') ? response()->json(['message' => $message]) : back()->with('success', $message);
    }
}

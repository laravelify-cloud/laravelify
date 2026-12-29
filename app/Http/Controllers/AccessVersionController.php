<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An open page asks here whether its account's access was changed, and loads again when it was.
 */
class AccessVersionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['version' => $request->user()->accessVersion()])->header('Cache-Control', 'no-store');
    }
}

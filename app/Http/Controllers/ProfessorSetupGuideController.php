<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ProfessorSetupGuideController extends Controller
{
    public function acknowledgeWelcome(Request $request)
    {
        if (!Schema::hasColumn('users', 'professor_setup_guide_seen_at')) {
            return response()->json(['show_welcome' => false]);
        }

        $updated = User::whereKey($request->session()->get('loginId'))
            ->where('role', 2)
            ->whereNull('professor_setup_guide_seen_at')
            ->update(['professor_setup_guide_seen_at' => now()]);

        return response()->json(['show_welcome' => $updated === 1]);
    }
}

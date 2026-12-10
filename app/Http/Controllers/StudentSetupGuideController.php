<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class StudentSetupGuideController extends Controller
{
    public function acknowledgeWelcome(Request $request)
    {
        $updated = User::whereKey($request->session()->get('loginId'))
            ->where('role', 0)
            ->whereNull('student_setup_guide_seen_at')
            ->update(['student_setup_guide_seen_at' => now()]);

        return response()->json(['show_welcome' => $updated === 1]);
    }
}

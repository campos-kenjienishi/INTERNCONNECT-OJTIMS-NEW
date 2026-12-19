<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\Professor;
use App\Models\Courses;
use Illuminate\Support\Str;
Use App\Mail\TemporaryPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Mail;
use App\Helpers\AuditLogger;

class MaintenanceController extends Controller
{

    public function maintenance(){

        $user=array();
        if(Session::has('loginId')){
    
            $user=User::where('id','=', Session::get('loginId'))->first();
                    }

        $data=Courses::all();
        $academicSettingsReady = \Illuminate\Support\Facades\Schema::hasTable('academic_periods');
        $academicPeriod = $academicSettingsReady ? \App\Models\AcademicPeriod::where('is_default', true)->where('is_open', true)->first() : null;
        $retentionWorkspace = app(DataRetentionController::class)->workspace(request(), app(\App\Services\DataRetentionService::class));

    return view('ojtCoordinator.maintenance', compact('data','user', 'retentionWorkspace', 'academicSettingsReady', 'academicPeriod'));
        
    }
    public function courses(Request $request){
        
        
        $courses =new Courses();
        $courses->course = $request->course;
        $courses->acronym = $request->acronym;
        $res = $courses->save();
        
        if($res){
            AuditLogger::log(
                'Maintenance',
                'Create',
                'Added program: ' . $courses->course . ' (' . $courses->acronym . ')',
                Session::get('loginId') ?? null,
                null,
                ['course' => $courses->course, 'acronym' => $courses->acronym]
            );
            return back()->with('success','You have added the program successfully!');
        }
        else{
            return back()->with('fail','Oh no! Something went wrong.');
        }
    }

    public function updateCourse(Request $request, $id)
    {
        $course = Courses::find($id);

        if (!$course) {
            return redirect()->back()->with('error', 'Program not found.');
        }

        $oldValues = [
            'course' => $course->course,
            'acronym' => $course->acronym,
        ];

        $course->course = $request->course;
        $course->acronym = $request->acronym;
        $res = $course->save();

        if ($res) {
            AuditLogger::log(
                'Maintenance',
                'Update',
                'Updated program: ' . $course->course . ' (' . $course->acronym . ')',
                Session::get('loginId') ?? null,
                $oldValues,
                ['course' => $course->course, 'acronym' => $course->acronym]
            );

            return back()->with('success', 'Program updated successfully.');
        }

        return back()->with('fail', 'Oh no! Something went wrong.');
    }




    public function remove(Request $request, $id)
    {

        $data = Courses::find($id);

        if (!$data) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Program not found.'], 404);
            }
            return redirect()->back()->with('error', 'Program not found.');
        }
    
        $data->delete();
        if($data){
            AuditLogger::log(
                'Maintenance',
                'Delete',
                'Deleted program: ' . $data->course . ' (' . $data->acronym . ')',
                Session::get('loginId') ?? null,
                ['course_id' => $data->id, 'course' => $data->course, 'acronym' => $data->acronym],
                null
            );
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Program removed successfully.']);
        }

        return redirect()->back();
    }
    
    public function auditTrail()
    {
        // Get the logged-in coordinator info
        $data = [];
        if (Session::has('loginId')) {
            $data = User::where('id', Session::get('loginId'))->first();
        }

        // Fetch all audit logs for display in coordinator tab, latest first
        $logs = \App\Models\AuditLog::orderBy('created_at', 'desc')->get();
        $actionCounts = $logs->countBy(fn ($log) => strtolower(trim((string) $log->action)));

        $securitySummary = null;
        $securityRecords = collect();

        if (\Illuminate\Support\Facades\Schema::hasTable('upload_security_records')) {
            $securityQuery = \App\Models\UploadSecurityRecord::query();
            $securitySummary = [
                'active' => (clone $securityQuery)->where('lifecycle_status', 'active')->count(),
                'clean' => (clone $securityQuery)->where('lifecycle_status', 'active')->where('scan_status', 'clean')->count(),
                'unscanned' => (clone $securityQuery)->where('lifecycle_status', 'active')->where('scan_status', 'disabled')->count(),
                'issues' => (clone $securityQuery)->whereIn('lifecycle_status', ['missing', 'integrity_failed', 'unreadable'])->count(),
            ];
            $securityRecords = $securityQuery->latest()->orderByDesc('id')->get();
        }

        // Return the coordinator audit log view
        return view('ojtCoordinator.audit', compact('logs', 'actionCounts', 'data', 'securitySummary', 'securityRecords'));
    }

    /**
     * Synchronize official academic programs with PUPTAS Admission System.
     */
    public function syncProgramsFromPuptas(Request $request, \App\Services\SyncProgramsFromPuptas $syncer)
    {
        $force = $request->boolean('force', true);
        $result = $syncer->execute($force);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($result);
        }

        if ($result['success']) {
            return redirect()->back()->with('success', $result['message']);
        }

        return redirect()->back()->with('fail', $result['message'] ?: 'Failed to sync programs with PUPTAS.');
    }
    
}

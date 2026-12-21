<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MisStaffDirectoryService;
use Illuminate\Http\JsonResponse;

class AgentController extends Controller
{
    public function index(MisStaffDirectoryService $directory): JsonResponse
    {
        $rows = $directory->transferCandidates();

        $data = $rows->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role instanceof \BackedEnum ? $u->role->value : (string) $u->role,
            'mis_admin_id' => $u->mis_admin_id,
            'mis_role' => $u->mis_role,
            'phone' => $u->phone,
            'is_superadmin' => $u->isMisSuperadmin(),
        ]);

        return response()->json(['data' => $data]);
    }
}

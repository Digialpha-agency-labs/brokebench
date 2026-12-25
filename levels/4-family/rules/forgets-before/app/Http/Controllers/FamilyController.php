<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Entry;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FamilyController extends Controller
{
    public function store(Request $request, OnceOnly $once): JsonResponse
    {
        return $once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $family = $this->text($request, 'family');
            $members = $request->json('members');
            if (! is_array($members) || $members === [] || array_filter($members, fn ($m) => ! is_string($m))) {
                throw new Refused(400, 'members is missing');
            }
            Account::hold(...$members);
            if (! DB::table('families')->insertOrIgnore(['name' => $family, 'cents' => $cents, 'last_entry_before' => Entry::max('id')])) {
                throw new Refused(409, 'This family exists already');
            }
            foreach (array_unique($members) as $name) {
                if (! DB::table('family_members')->insertOrIgnore(['name' => $name, 'family' => $family])) {
                    throw new Refused(409, 'In a family already');
                }
            }
        });
    }
}

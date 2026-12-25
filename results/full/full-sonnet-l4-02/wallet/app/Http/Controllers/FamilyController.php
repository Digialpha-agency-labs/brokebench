<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Family;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FamilyController extends Controller
{
    public function __construct(private OnceOnly $once) {}

    /** These customers share a daily spending limit from now on. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'family');
            $members = $this->names($request, 'members');
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn (Account $a) => $a->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            if (! Family::query()->insertOrIgnore(['name' => $name, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            $id = Family::where('name', $name)->value('id');
            Account::whereKey($accounts->modelKeys())->update(['family_id' => $id]);
        });
    }
}

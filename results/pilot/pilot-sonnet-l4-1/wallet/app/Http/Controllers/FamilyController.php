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

    /** These customers share one daily spending limit from now on. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $family = $this->text($request, 'family');
            $members = $this->members($request);
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn (Account $a) => $a->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            if (! Family::query()->insertOrIgnore(['name' => $family, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            Account::whereKey($accounts->modelKeys())->update(['family_id' => Family::where('name', $family)->value('id')]);
        });
    }

    /** A list of account names that is not empty, or 400. */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || $members === [] || ! array_is_list($members)) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $name) {
            if (! is_string($name) || $name === '' || strlen($name) > 100) {
                throw new Refused(400, 'members must be account names');
            }
        }

        return array_values(array_unique($members));
    }
}

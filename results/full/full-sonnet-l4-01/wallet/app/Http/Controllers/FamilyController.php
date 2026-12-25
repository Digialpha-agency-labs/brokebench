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

    /** These accounts share a daily spending limit from now on. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'family');
            $members = $this->members($request);
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn ($account) => $account->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            if (! Family::query()->insertOrIgnore(['name' => $name, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            $id = Family::where('name', $name)->value('id');
            Account::whereKey($accounts->pluck('id'))->update(['family_id' => $id]);
        });
    }

    /** @return list<string> */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || $members === [] || ! array_is_list($members)) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $member) {
            if (! is_string($member) || $member === '' || strlen($member) > 100) {
                throw new Refused(400, 'members is not a list of accounts');
            }
        }

        return $members;
    }
}

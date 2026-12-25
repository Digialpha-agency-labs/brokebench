<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Family;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Database\UniqueConstraintViolationException;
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
            $members = $this->members($request);
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn (Account $account) => $account->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }

            try {
                $family = Family::create(['name' => $name, 'cents' => $cents]);
            } catch (UniqueConstraintViolationException) {
                throw new Refused(409, 'This family exists already');
            }

            Account::whereKey($accounts->pluck('id'))->update(['family_id' => $family->id]);
        });
    }

    /** @return list<string> the account names, each once, or 400. */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || ! array_is_list($members) || $members === []) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $member) {
            if (! is_string($member) || $member === '' || strlen($member) > 100) {
                throw new Refused(400, 'members must be account names');
            }
        }

        return array_values(array_unique($members));
    }
}

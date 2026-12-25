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

    /** These customers belong together and share one limit per day. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'family');
            $members = $this->members($request);

            // Accounts first, then the family: the same order as when a member spends.
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn (Account $account) => $account->family_id !== null)) {
                throw new Refused(409, 'One of them is in a family already');
            }
            try {
                $family = Family::create(['name' => $name, 'daily_cents' => $cents]);
            } catch (UniqueConstraintViolationException) {
                throw new Refused(409, 'This family exists already');
            }
            Account::query()->whereIn('id', $accounts->pluck('id'))->update(['family_id' => $family->id]);
        });
    }

    /** The account names, each once, or 400. */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || $members === [] || ! array_is_list($members)) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $member) {
            if (! is_string($member) || $member === '' || strlen($member) > 100) {
                throw new Refused(400, 'members is not a list of account names');
            }
        }

        return array_values(array_unique($members));
    }
}

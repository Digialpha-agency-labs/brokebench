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

    /** These customers belong together and share a daily limit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'family');
            $members = $this->members($request);
            // Holding the accounts waits for payments that are under way, so they count too.
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn (Account $account) => $account->family_id !== null)) {
                throw new Refused(409, 'One of them is in a family already');
            }
            if (! Family::query()->insertOrIgnore(['name' => $name, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            $family = Family::where('name', $name)->firstOrFail();
            Account::whereKey($accounts->modelKeys())->update(['family_id' => $family->id]);
        });
    }

    /** The names of the members, each one once, or 400. */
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

        return array_values(array_unique($members, SORT_STRING));
    }
}

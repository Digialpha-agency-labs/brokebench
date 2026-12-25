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

    /** These accounts belong together and share a daily limit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $name = $this->text($request, 'family');
            $members = $this->members($request);

            // Holding the accounts lets a payment in progress finish first, and keeps them out of a second family.
            $accounts = Account::hold(...$members);
            if ($accounts->whereNotNull('family_id')->isNotEmpty()) {
                throw new Refused(409, 'One of the members is in a family already');
            }
            if (! Family::query()->insertOrIgnore(['name' => $name, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            Account::whereKey($accounts->modelKeys())->update(['family_id' => Family::where('name', $name)->value('id')]);
        });
    }

    /** The names in the list, each one once, or 400. */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || $members === [] || ! array_is_list($members)) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $member) {
            if (! is_string($member) || $member === '' || strlen($member) > 100) {
                throw new Refused(400, 'members must be a list of account names');
            }
        }

        return array_values(array_unique($members, SORT_STRING));
    }
}

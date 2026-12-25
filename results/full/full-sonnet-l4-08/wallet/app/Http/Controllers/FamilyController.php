<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Support\OnceOnly;
use App\Support\Refused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            if (! DB::table('families')->insertOrIgnore(['name' => $family, 'daily_cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            if ($accounts->contains(fn (Account $a) => $a->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            Account::whereKey($accounts->modelKeys())->update(['family_id' => DB::table('families')->where('name', $family)->value('id')]);
        });
    }

    /** @return list<string> */
    private function members(Request $request): array
    {
        $members = $request->json('members');
        if (! is_array($members) || $members === [] || ! array_is_list($members)) {
            throw new Refused(400, 'members is missing');
        }
        foreach ($members as $name) {
            if (! is_string($name) || $name === '' || strlen($name) > 100) {
                throw new Refused(400, 'members is missing');
            }
        }

        return array_values(array_unique($members));
    }
}

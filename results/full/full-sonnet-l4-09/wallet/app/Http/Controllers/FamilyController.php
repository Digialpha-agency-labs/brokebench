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
            $family = $this->text($request, 'family');
            $members = $this->names($request, 'members');
            $accounts = Account::hold(...$members);
            if (! Family::query()->insertOrIgnore(['name' => $family, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            if ($accounts->contains(fn ($a) => $a->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            Account::whereKey($accounts->modelKeys())->update(['family_id' => Family::where('name', $family)->value('id')]);
        });
    }

    /** @return list<string> a list of account names without repeats, or 400. */
    private function names(Request $request, string $field): array
    {
        $names = $request->json($field);
        if (! is_array($names) || $names === [] || ! array_is_list($names)) {
            throw new Refused(400, "$field is missing");
        }
        foreach ($names as $name) {
            if (! is_string($name) || $name === '' || strlen($name) > 100) {
                throw new Refused(400, "$field is missing");
            }
        }

        return array_values(array_unique($names));
    }
}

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

    /** These accounts belong together and share one daily limit. */
    public function store(Request $request): JsonResponse
    {
        return $this->once->run($request, function () use ($request) {
            $cents = $this->cents($request);
            $family = $this->text($request, 'family');
            $members = $this->names($request, 'members');
            $accounts = Account::hold(...$members);
            if ($accounts->contains(fn ($a) => $a->family_id !== null)) {
                throw new Refused(409, 'Already in a family');
            }
            if (! Family::query()->insertOrIgnore(['name' => $family, 'cents' => $cents])) {
                throw new Refused(409, 'This family exists already');
            }
            $id = Family::where('name', $family)->value('id');
            Account::whereKey($accounts->modelKeys())->update(['family_id' => $id]);
        });
    }

    /** A list of at least one account name without repeats, or 400. */
    private function names(Request $request, string $field): array
    {
        $names = $request->json($field);
        if (! is_array($names) || $names === [] || ! array_is_list($names)) {
            throw new Refused(400, "$field is missing");
        }
        foreach ($names as $name) {
            if (! is_string($name) || $name === '' || strlen($name) > 100) {
                throw new Refused(400, "$field has a bad name");
            }
        }

        return array_values(array_unique($names));
    }
}

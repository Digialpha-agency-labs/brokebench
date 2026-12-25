<?php

namespace App\Support;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Handles the Idempotency-Key: the work is done once, a repeated request gets the first answer again. */
class OnceOnly
{
    public function run(Request $request, Closure $work): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if ($key === '' || strlen($key) > 200) {
            throw new Refused(400, 'Idempotency-Key is missing');
        }
        $fingerprint = hash('sha256', $request->path().json_encode($request->json()->all()));

        [$status, $error] = DB::transaction(function () use ($key, $fingerprint, $work) {
            if (! DB::table('request_keys')->insertOrIgnore(['key' => $key, 'fingerprint' => $fingerprint])) {
                $first = DB::table('request_keys')->where('key', $key)->first();

                return $first->fingerprint === $fingerprint ? [$first->status, $first->error] : [422, 'This key was used for a different request'];
            }

            try {
                DB::transaction(fn () => $work());
                [$status, $error] = [200, null];
            } catch (Refused $no) {
                [$status, $error] = [$no->status, $no->getMessage()];
            }
            DB::table('request_keys')->where('key', $key)->update(['status' => $status, 'error' => $error]);

            return [$status, $error];
        }, 10);

        return response()->json($status === 200 ? ['ok' => true] : ['ok' => false, 'error' => $error], $status);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Consent;

use App\Actions\Consent\RecordConsent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * `POST <endpoint>`: the runtime's consent beacon, a `text/plain` JSON body
 * sent with fetch. Stateless by route (routes/consent.php): no session, no
 * cookies, no auth. The answer carries no body; its status tells the runtime
 * whether to try again, so every answer allows any origin to read it.
 */
class BeaconController extends Controller
{
    public function __invoke(Request $request, RecordConsent $record): Response
    {
        $result = $record->execute($request->getContent(), $request->ip(), $request->userAgent());

        return response()->noContent($result->value, ['Access-Control-Allow-Origin' => '*']);
    }
}

<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use MongoDB\BSON\ObjectId;

/** A retry identifies one actor's original write; email alone cannot establish that identity. */
class UserCreationAttempt
{
    public readonly ObjectId $id;
    private readonly string $fingerprint;

    public function __construct(Request $request)
    {
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && !Str::isUuid($key), 422, 'The creation request identifier must be a UUID.');
        $this->id = $key === null ? new ObjectId() : new ObjectId(substr(hash('sha256', 'user-create:'.$request->user()->getKey().':'.$key), 0, 24));
        $this->fingerprint = hash('sha256', json_encode(Arr::sortRecursive($request->all()), JSON_THROW_ON_ERROR));
    }

    public function attributes(): array
    {
        return ['_id' => $this->id, 'creationPayloadHash' => $this->fingerprint];
    }

    public function committedUser(): ?User
    {
        $user = User::query()->readPreference('primary')->find($this->id);
        if ($user && !hash_equals($this->fingerprint, (string) $user->creationPayloadHash)) {
            throw new HttpResponseException(response()->json(['code' => 'CREATION_REQUEST_MISMATCH',
                'message' => 'This creation request already succeeded with different details. Reload the user list before starting another account.'], 409));
        }
        return $user;
    }
}

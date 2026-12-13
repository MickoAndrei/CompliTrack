<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserProfileStatusBoundaryTest extends TestCase
{
    public function test_profile_update_rejects_account_status_before_loading_a_user(): void
    {
        foreach ([true, false, null] as $value) {
            $request = Request::create('/api/v1/users/0123456789abcdef01234567', 'PATCH', ['isActive' => $value]);
            try {
                app(UserController::class)->update($request, '0123456789abcdef01234567');
                $this->fail('Profile update must not change account status.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('isActive', $exception->errors());
            }
        }
    }
}

<?php

namespace App\Services;

use App\Models\SyusrmasUser;
use App\Models\UserValidation;
use Exception;
use Illuminate\Support\Facades\DB;

class AuthenticationService
{
   
    public function authenticate(string $username, string $password): SyusrmasUser
    {
        $userName = strtoupper(trim($username));

        $user = SyusrmasUser::query()
            ->where('USERCODE', $userName)
            ->first();
// dd( $user);
        if (! $user) {
            throw new Exception('Invalid User Id, Type a valid User Id and then Proceed...');
        }

        // Check USER_VALIDATION table for active status
         $userCode = strtoupper(trim((string) ($user->getAttribute('USERCODE') ?? $user->getAuthIdentifier() ?? $userName)));

        $validation = UserValidation::query()
            ->whereRaw('UPPER(TRIM(USERCODE)) = ?', [$userName])
            ->first();
            // dd($validation);
        if (! $validation) {
            throw new Exception('User is not registered in validation system.');
        }

        if (strtoupper(trim((string) $validation->status)) !== 'ACT') {
            throw new Exception('User account is not active. Contact your administrator.');
        }

        $storedPassword = (string) ($user->USERPAWD ?? $user->userpawd ?? '');
// dd($storedPassword);
        if ($storedPassword === '') {
            throw new Exception('User password not configured in system.');
        }

        if ($this->validatePassword($userName, $password, $storedPassword)) {
            return $user;
        }

        throw new Exception('Incorrect Password. Type the Correct Password and Try again (Password is Case Sensitive).');
    }

   
    private function validatePassword(string $userName, string $plainPassword, string $storedPassword): bool
    {
      
        if ($plainPassword === $storedPassword) {
            return true;
        }

        if (strcasecmp($plainPassword, $storedPassword) === 0) {
            return true;
        }

        try {
            $result = DB::connection('oracle')->selectOne(
                "SELECT stlbas.dfn_create_password_encrypted(:user_code, :plain_password) AS encrypted_password FROM dual",
                [
                    'user_code' => $userName,
                    'plain_password' => $plainPassword,
                ]
            );

            $encryptedPassword = (string) ($result->encrypted_password ?? '');
// dd($encryptedPassword);
            if ($encryptedPassword !== '' && $encryptedPassword === $storedPassword) {
                //   dd($encryptedPassword,$storedPassword);
                return true;
                    
            }
        } catch (Exception $e) {
            return false;
        }
  

        return false;
    }
}

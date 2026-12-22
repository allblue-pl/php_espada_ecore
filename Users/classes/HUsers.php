<?php namespace EC\Users;
defined('_ESPADA') or die(NO_ACCESS);

use E, EC;
use EC\Config\HConfig;
use EC\Database\MDatabase;
use EC\Date\HDate;
use EC\ELibs\MELibs;
use EC\Hash\HHash;
use EC\Strings\HStrings;
use EC\Text\HText;
use Exception;

class HUsers {
    const Exists_Login  = 1;
    const Exists_Email  = 2;

	const HashRounds_Default = 12;

	const Password_MinCharacters = 16;

    const LogInError_UserDoesNotExist   = 0;
    const LogInError_UserNotActive      = 1;
    const LogInError_UserNotConfirmed   = 2;
    const LogInError_WrongPassword      = 3;


	static public function Activate(MDatabase $db, $userId, bool $active,
            &$existingActiveUserId = null): bool {
        $rUser = (new TUsers($db))->row_ByPKs([ $userId ]);
        if ($rUser === null)    
            throw new \Exception('User does not exist.');

        if ($active) {
            if (self::Exists_ByHash($db, $rUser['Type'], $rUser['LoginHash'], 
                    [ $rUser['Id'] ], $existingActiveUserId, true))
                return false;
        }

        try {
            (new TUsers($db))->update_Where([ 
                'Active' => $active,
            ], [
                [ 'Id', '=', $userId ]
            ]);
        } catch (Exception $e) {
            return false;
        }

        return true;
	}

	static public function ChangePassword(MDatabase $db, $userId,
			$newPassword): bool {
		$newPassword_Hash = self::GetPasswordHash($newPassword);

		try {
            (new TUsers($db))->update_Where(
                [ 'PasswordHash' => $newPassword_Hash ],
                [[ 'Id', '=', $userId ]]);
        } catch (Exception $e) {
            return false;
        }

        return true;
	}

    static public function CheckEmailHash($email, $emailHash) {
		return HHash::CheckPassword($email, $emailHash);
	}

    static public function CheckLoginAndPassword(MDatabase $db, int $type, 
            string $login, string $password, ?int &$errorCode) {
        $login = trim(mb_strtolower($login));

        $testUsers = self::GetTestUsers();
		foreach ($testUsers as $testUser) {
            if ($testUser['type'] !== $type || $testUser['login'] !== $login)
                continue;

            $authenticated = false;
            if (array_key_exists('passwordHash', $testUser))
                $authenticated = HHash::CheckPassword($password, $testUser['passwordHash']);
            else if (array_key_exists('password', $testUser))
                $authenticated = $testUser['password'] === $password;

            if (!$authenticated) {
                $errorCode = self::LogInError_WrongPassword;
			    return null;
            }

            $user = [];

            $user['id'] = $testUser['id'];
            $user['login'] = $login;
            $user['groups'] = explode(',',
                    str_replace(' ', '', $testUser['groups']));
            $user['permissions'] = HPermissions::Get_FromGroups($user['groups']);
            
            $row = (new TUsers($db))->row_Where([[ 'Id', '=', $user['id'] ]]);
            if ($row === null)
                throw new \Exception("Test user row for '{$login}' does not exist.");

            if (!$row['Active']) {
                $errorCode = self::LogInError_UserNotActive;
                return null;
            }

            return $user;
		}

		$salt = HHash::Salt();
        $loginHash = self::GetLoginHash($login);

		$row = (new TUsers($db))->row_Where([
            [ 'Type', '=', $type ],
			[ 'LoginHash', '==', $loginHash ],
        ]);

		if ($row === null) {
            $errorCode = self::LogInError_UserDoesNotExist;
			return null;
        }

		if (!self::CheckPasswordHash($password, $row['PasswordHash'])) { 
            $errorCode = self::LogInError_WrongPassword;
			return null;
        }

        if (password_needs_rehash($row["PasswordHash"], PASSWORD_ARGON2ID)) {
            $newPasswordHash = self::GetPasswordHash($password);

            try {
                (new TUsers($db))->update_Where(
                    [ 'PasswordHash' => $newPasswordHash ],
                    [[ 'Id', '=', $row["Id"] ]]);
            } catch (Exception $e) {
                if (EDEBUG)
                    throw $e;
            }
        }

        if (!$row['Active']) {
            $errorCode = self::LogInError_UserNotActive;
            return null;
        }

        if (!$row['Confirmed']) {
            $errorCode = self::LogInError_UserNotConfirmed;
            return null;
        }

		return [
			'id' => $row['Id'],
			'login' => $login,
			'groups' => $row['Groups'],
			'permissions' => $row['Groups_Permissions'],
		];
	}

	static public function CheckPasswordStrength($password) {
		if(strlen($password) < self::Password_MinCharacters)
			return false;
		if (!preg_match('#[A-Z]#', $password))
			return false;
		if (!preg_match('#[a-z]#', $password))
			return false;
		if (!preg_match('#[0-9]#', $password))
			return false;
		if (!HStrings::ValidateChars($password, HStrings::GetCharsRegexp_Basic(), 
                $invalidChars))
			return false;

		return true;
	}

    static public function Delete(MDatabase $db, $userId): void {
        (new TUsers($db))->delete_ById($userId);
    }

    static public function Exists(MDatabase $db, int $type, string $login, 
            ?array $excludedIds = null, &$existingUserId = null, 
            $onlyActive = false) {
        $loginHash = self::GetLoginHash($login);

        if ($excludedIds === null)
            $excludedIds = [ -1 ];

        $where = [
            [ 'Id', 'NOT IN', $excludedIds ],
            [ 'LoginHash', '=', $loginHash ],
            [ 'Type', '=', $type ],
        ];
        if ($onlyActive)
            $where[] = [ 'Active', '=', true ];

        $row = (new TUsers($db))->row_Where($where);

        if ($row !== null) {
            $existingUserId = $row['Id'];
            return true;
        }
            
        $existingUserId = null;
        return;
    }

    static public function Exists_ByHash(MDatabase $db, int $type, 
            string $loginHash, ?array $excludedIds = null, 
            &$existingUserId = null, $onlyActive = false) {
        if ($excludedIds === null)
            $excludedIds = [ -1 ];

        $where = [
            [ 'Id', 'NOT IN', $excludedIds ],
            [ 'LoginHash', '=', $loginHash ],
            [ 'Type', '=', $type ]
        ];
        if ($onlyActive)
            $where[] = [ 'Active', '=', true ];

        $row = (new TUsers($db))->row_Where($where);

        if ($row !== null) {
            $existingUserId = $row['Id'];
            return true;
        }
            
        $existingUserId = null;
        return;
    }

	static public function Get(MDatabase $db, $userId) {
		return (new TUsers($db))->row_ByPKs([ $userId ]);
	}

	static public function GetTestUsers() {
		return HConfig::Get('Users', 'testUsers', []);
	}

	//
    // static public function Update(MDatabase $database,
	// 		$id, $login, $email, $password, $groups, $active)
    // {
	// 	$loginHash = self::GetLoginHash($login);
    //     $email_hash = self::GetEMailHash($email);
    //     $groups_string = implode(',', $groups);
	//
	// 	$db_id = $database->escapeInt($id);
    //     $db_login_hash = $database->escapeString($loginHash);
    //     $db_email_hash = $database->escapeString($email_hash);
    //     $db_groups_string = $database->escapeString($groups_string);
    //     $db_active = $database->escapeBool($active);
	//
	// 	if ($password !== null) {
	// 		$password_hash = self::GetPasswordHash($password);
	// 		$db_password_hash = $database->escapeString($password_hash);
	// 	}
	//
    //     $query = 'INSERT INTO Users_Users' .
    //              ' (id, loginHash, emailHash, groups, active';
	//
	// 	if ($password !== null)
	// 		$query .= ', passwordHash';
	//
	// 	$query .= ')' .
	// 		" VALUES({$db_id}, {$db_login_hash}, {$db_email_hash}" .
	// 		", {$db_groups_string}, {$db_active}";
	//
	// 	if ($password !== null)
	// 		$query .= ", {$db_password_hash}";
	//
	// 	$query .= ')' .
	// 		' ON DUPLICATE KEY UPDATE' .
	// 		' loginHash = VALUES(loginHash)' .
	// 		', emailHash = VALUES(emailHash)' .
	// 		', groups = VALUES(groups)' .
	// 		', active = VALUES(active)';
	//
	// 	if ($password !== null)
	// 		$query .= ', passwordHash = VALUES(passwordHash)';
	//
    //     if (!$database->query_Execute($query))
    //         return 0;
	//
	// 	if ($id === null)
    //     	return $database->getLastInsertedId();
	// 	else
	// 		return $id;
    // }

	static public function GetLoginHash($login, $hashRounds = null) {
        $hashRounds = $hashRounds === null ? self::GetHashRounds() : $hashRounds;

		return HHash::Get(HHash::Salt(), mb_strtolower($login),
				self::GetHashRounds());
	}

	static public function GetEmailHash($email, $hashRounds = null) {
        $hashRounds = $hashRounds === null ? self::GetHashRounds() : $hashRounds;

        return HHash::GetPassword(mb_strtolower($email), self::GetHashRounds());
    }

    static public function GetHashRounds() {
        return HConfig::Get('Users', 'hashRounds', 
                self::HashRounds_Default);
    }

    static public function GetPasswordHash(string $password): string {
        return HHash::GetPassword(HHash::Salt() . $password);
    }

    static public function InitSPK(MELibs $eLibs, string $userApiUri) {
        $eLibs->addTranslations('Users');
        $eLibs->setField('eUsers', [
            'userApiUri' => $userApiUri,
        ]);
    }

    static public function ResetPassword_CreateHash(MDatabase $db, 
            float $userId, string &$hash): bool {
        $hash = HHash::Generate(128);

        (new TResetPasswordHashes($db))->delete_Where([
            [ 'DateTime', '<', time() - HDate::Span_Day ],
        ]);

        try {
            (new TResetPasswordHashes($db))->update([[
                'Id' => null,
                'User_Id' => $userId,
                'DateTime' => time(),
                'Hash' => $hash,
            ]]);
        } catch (Exception $e) {
            return false;
        }

        return true;
    }

    static public function Update(MDatabase $db, int $type, int|null &$id, 
            string|null $login = null, string|null $email = null, 
            string|null $password = null, array|null $groups = null, 
            bool|null $confirmed = null, bool|null $active = null): void {
        $row = [
            'Id' => $id,
            'Type' => $type,
        ];

        if ($login !== null)
            $row['LoginHash'] = self::GetLoginHash($login);

        if ($email !== null)
            $row['EmailHash'] = self::GetEmailHash($email);

		if ($password !== null)
        $row['PasswordHash'] = self::GetPasswordHash($password);
		else if ($row['Id'] !== null) {
			$row_DB = (new TUsers($db))->row_ByPKs([ $row['Id'] ]);
			$row['PasswordHash'] = $row_DB['PasswordHash'];
		}

        if ($groups !== null)
            $row['Groups'] = $groups;

        if ($active !== null)
            $row['Active'] = $active ? true : false;

        if ($confirmed !== null)
            $row['Confirmed'] = $confirmed ? true : false;

        $tUsers = new TUsers($db);

        $tUsers->update([ $row ]);

        if ($id === null)
            $id = $tUsers->getLastInsertedId();
    }
    
    static public function ValidateEmail(MDatabase $db, $userType, 
            EC\Forms\CValidator $validator, $fieldName, $login, $userId) {
        $excludedIds = [ -1 ];
        if ($userId !== null)
            $excludedIds[] = $userId;

        if (self::Exists($db, $userType, $login, $excludedIds))
            $validator->fieldError($fieldName, HText::_('Users:Errors_UserAlreadyExists'));
    }

}

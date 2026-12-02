<?php

namespace App\Enums\Auth;

enum OtpPurpose: string
{
    case EMAIL_VERIFICATION = 'email_verification';
    case PASSWORD_RESET = 'password_reset';
}

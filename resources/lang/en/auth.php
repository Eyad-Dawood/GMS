<?php

declare(strict_types=1);

return [
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    'invalid_credentials' => 'Invalid credentials.',
    'invalid_token' => 'Invalid token.',
    'unauthenticated' => 'Unauthenticated.',
    'unauthorized_access' => 'Unauthorized. Insufficient permissions.',
    'successfully_logged_out' => 'Successfully logged out.',
    'token_expired' => 'Token has expired.',
    'token_invalid' => 'Token is invalid.',
    'token_error' => 'Token error.',

    'email_not_verified' => 'Your email address is not verified.',
    'email_already_verified' => 'Your email address is already verified.',
    'email_verified_successfully' => 'Email verified successfully.',
    'verification_otp_sent' => 'Verification OTP has been sent to your email.',
    'password_reset_otp_sent' => 'Password reset OTP has been sent to your email.',
    'password_reset_successfully' => 'Password has been reset successfully.',
    'invalid_otp' => 'The provided OTP code is invalid.',
    'otp_expired' => 'The OTP code has expired.',

    'otp_email_verification_subject' => 'Verify Your Email Address',
    'otp_email_verification_line' => 'Use the verification code below to verify your email address:',
    'otp_password_reset_subject' => 'Reset Your Password',
    'otp_password_reset_line' => 'Use the verification code below to reset your password:',
    'otp_code_line' => 'Your OTP code is: :code',
    'otp_expires_line' => 'This code will expire in :minutes minutes.',
    'otp_ignore_line' => 'If you did not request this, please ignore this email.',
];

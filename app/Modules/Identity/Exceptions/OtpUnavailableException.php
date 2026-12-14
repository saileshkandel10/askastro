<?php

namespace App\Modules\Identity\Exceptions;

use RuntimeException;

/** OTP provider not configured / unavailable. Controllers map this to 503. */
class OtpUnavailableException extends RuntimeException {}

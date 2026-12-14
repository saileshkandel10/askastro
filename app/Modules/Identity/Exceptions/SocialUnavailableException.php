<?php

namespace App\Modules\Identity\Exceptions;

use RuntimeException;

/** Social provider not configured / unavailable. Controllers map this to 503. */
class SocialUnavailableException extends RuntimeException {}

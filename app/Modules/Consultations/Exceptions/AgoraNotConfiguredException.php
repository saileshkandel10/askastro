<?php

namespace App\Modules\Consultations\Exceptions;

use RuntimeException;

/**
 * Audio/video consultation requested while Agora credentials
 * (consultation.agora_app_id / agora_app_certificate) are not configured.
 * Controllers should map this to HTTP 503. Chat is never blocked by this.
 */
class AgoraNotConfiguredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Agora is not configured; audio/video consultations are unavailable.');
    }
}

<?php

namespace App\Services\Frigate;

use RuntimeException;

/**
 * Message MQTT rejeté. Le message d'erreur ne reprend jamais le contenu reçu.
 */
class InvalidFrigateMessage extends RuntimeException {}

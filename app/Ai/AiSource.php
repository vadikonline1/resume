<?php

namespace App\Ai;

/**
 * Cine plătește apelul: cheia proprie a utilizatorului sau agentul platformei (contra cost).
 */
enum AiSource: string
{
    case Own = 'own';

    case Platform = 'platform';
}

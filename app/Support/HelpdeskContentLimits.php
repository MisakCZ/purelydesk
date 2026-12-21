<?php

namespace App\Support;

final class HelpdeskContentLimits
{
    public const TEXT_CHARACTERS = 16000;

    public const STORED_HTML_BYTES = 65000;

    public const MAIL_BYTES = 26 * 1024 * 1024;

    public const MIME_DEPTH = 12;

    public const MIME_PARTS = 100;
}

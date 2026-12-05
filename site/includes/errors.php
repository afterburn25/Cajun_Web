<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

/** A deliberate, non-secret correction that an administrator can act on. */
final class AdminCorrectiveException extends RuntimeException {}

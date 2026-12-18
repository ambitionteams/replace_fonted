<?php

namespace App\Services\Mcp;

/** A client-safe tool error: returned to the AI as a tool result with isError, never a stack trace. */
class ToolError extends \RuntimeException {}

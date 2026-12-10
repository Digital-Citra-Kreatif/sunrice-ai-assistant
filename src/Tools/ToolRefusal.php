<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use RuntimeException;

/** A tool declining what it was asked, with a message for the model. */
final class ToolRefusal extends RuntimeException {}

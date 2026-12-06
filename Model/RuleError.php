<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * An invalid rules text. Carries the line number and a reason code, so the settings form can show a
 * translated message. The English message is the fallback outside Matomo (unit tests).
 * The message never repeats the rejected text itself, only values that passed a strict pattern.
 */
final class RuleError extends \InvalidArgumentException
{
    public const NOT_TEXT = 'NotText';
    public const TOO_LONG = 'TooLong';
    public const TOO_MANY = 'TooMany';
    public const FIELD_COUNT = 'FieldCount';
    public const CLICK_ID_INVALID = 'ClickIdInvalid';
    public const CLICK_ID_RESERVED = 'ClickIdReserved';
    public const CLICK_ID_DUPLICATE = 'ClickIdDuplicate';
    public const SOURCE_INVALID = 'SourceInvalid';
    public const MEDIUM_INVALID = 'MediumInvalid';
    public const CAMPAIGN_INVALID = 'CampaignInvalid';

    private const MESSAGES = [
        self::NOT_TEXT => 'The rules must be UTF-8 text.',
        self::TOO_LONG => 'The rules may contain at most %2$s characters.',
        self::TOO_MANY => 'Line %1$s: at most %2$s rules are allowed.',
        self::FIELD_COUNT => 'Line %1$s: expected 4 fields "click ID | source | medium | campaign name", found %2$s.',
        self::CLICK_ID_INVALID => 'Line %1$s: the click ID must start with a letter and contain 2 to 40 lower-case letters, digits or underscores.',
        self::CLICK_ID_RESERVED => 'Line %1$s: "%2$s" is a campaign parameter and cannot be used as a click ID.',
        self::CLICK_ID_DUPLICATE => 'Line %1$s: the click ID "%2$s" is already used in line %3$s.',
        self::SOURCE_INVALID => 'Line %1$s: the source must have 1 to 50 lower-case letters, digits, ".", "_" or "-" and start with a letter or digit.',
        self::MEDIUM_INVALID => 'Line %1$s: the medium must have 1 to 50 lower-case letters, digits, ".", "_" or "-" and start with a letter or digit.',
        self::CAMPAIGN_INVALID => 'Line %1$s: the campaign name must not be empty, may have at most 200 characters once URL-encoded (a space or bracket counts 3, an umlaut 6) and no control characters, "," or ";".',
    ];

    /** @var int */
    private $lineNumber;

    /** @var string */
    private $reason;

    /** @var array */
    private $arguments;

    /**
     * @param int $lineNumber one-based line of the rules text, 0 for the whole text
     * @param string $reason one of the constants above
     * @param array $arguments further message arguments (%2$s, %3$s)
     */
    public function __construct($lineNumber, $reason, array $arguments = [])
    {
        $this->lineNumber = (int) $lineNumber;
        $this->reason = (string) $reason;
        $this->arguments = array_values($arguments);
        $template = isset(self::MESSAGES[$this->reason]) ? self::MESSAGES[$this->reason] : 'Line %1$s: invalid rule.';
        parent::__construct(vsprintf($template, array_merge([$this->lineNumber], $this->arguments, ['', ''])));
    }

    public function getLineNumber(): int
    {
        return $this->lineNumber;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Arguments for the translated message: the line number first, then the reason specific values.
     */
    public function getTranslationArguments(): array
    {
        return array_merge([$this->lineNumber], $this->arguments);
    }
}

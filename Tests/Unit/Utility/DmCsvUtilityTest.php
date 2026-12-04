<?php

declare(strict_types=1);

namespace DirectMailTeam\DirectMail\Tests\Unit\Utility;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use DirectMailTeam\DirectMail\Utility\DmCsvUtility;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DmCsvUtilityTest extends UnitTestCase
{
    private const DEFAULT_FIELD_LIST = [
        'uid',
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'title',
        'email',
        'phone',
        'www',
        'address',
        'company',
        'city',
        'zip',
        'country',
        'fax',
        'module_sys_dmail_category',
        'module_sys_dmail_html',
    ];

    private mixed $previousDmConfig = null;
    private bool $hadDmConfig = false;
    private DmCsvUtility $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hadDmConfig = array_key_exists('direct_mail', $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'] ?? []);
        $this->previousDmConfig = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['direct_mail'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['direct_mail'] = [];
        $this->subject = new DmCsvUtility();
    }

    protected function tearDown(): void
    {
        if ($this->hadDmConfig) {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['direct_mail'] = $this->previousDmConfig;
        } else {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['direct_mail']);
        }
        parent::tearDown();
    }

    #[Test]
    public function rearrangeCsvValuesParsesPlainCsvWithoutHeaderRow(): void
    {
        $csv = "Jane Doe,jane@example.com\nJohn Smith,john@example.com";

        $result = $this->subject->rearrangeCsvValues(
            $this->subject->getCsvValues($csv),
            self::DEFAULT_FIELD_LIST
        );

        self::assertSame([
            ['name' => 'Jane Doe', 'email' => 'jane@example.com'],
            ['name' => 'John Smith', 'email' => 'john@example.com'],
        ], $result);
    }

    #[Test]
    public function rearrangeCsvValuesParsesPlainCsvWithEmptyTabPaddedNameColumn(): void
    {
        $csv = "\t,\tjane@example.com\r\n\t,\tjohn@example.com";

        $result = $this->subject->rearrangeCsvValues(
            $this->subject->getCsvValues($csv),
            self::DEFAULT_FIELD_LIST
        );

        self::assertSame([
            ['name' => '', 'email' => 'jane@example.com'],
            ['name' => '', 'email' => 'john@example.com'],
        ], $result);
    }

    #[Test]
    public function rearrangeCsvValuesSkipsHeaderRowAndMapsUserPrefixedFields(): void
    {
        $csv = "name,email,user_segment\nJane Doe,jane@example.com,vip\nJohn Smith,john@example.com,retail";

        $result = $this->subject->rearrangeCsvValues(
            $this->subject->getCsvValues($csv),
            self::DEFAULT_FIELD_LIST
        );

        self::assertSame([
            ['name' => 'Jane Doe', 'email' => 'jane@example.com', 'user_segment' => 'vip'],
            ['name' => 'John Smith', 'email' => 'john@example.com', 'user_segment' => 'retail'],
        ], $result);
    }

    #[Test]
    public function rearrangeCsvValuesAppliesOverrideAndAccumulationModifiers(): void
    {
        $csv = implode("\n", [
            'name,email,module_sys_dmail_html[=1],module_sys_dmail_category[+1],module_sys_dmail_category[+2]',
            'Jane Doe,jane@example.com,1,1,1',
            'John Smith,john@example.com,0,0,1',
        ]);

        $result = $this->subject->rearrangeCsvValues(
            $this->subject->getCsvValues($csv),
            self::DEFAULT_FIELD_LIST
        );

        self::assertSame([
            [
                'name' => 'Jane Doe',
                'email' => 'jane@example.com',
                'module_sys_dmail_html' => '1',
                'module_sys_dmail_category' => 3,
            ],
            [
                'name' => 'John Smith',
                'email' => 'john@example.com',
                'module_sys_dmail_category' => 2,
            ],
        ], $result);
    }

    #[Test]
    public function rearrangeCsvValuesHandlesOmittedEmptyColumnsAndAdditionalRecipientFields(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['direct_mail'] = [
            'addRecipFields' => 'custom_field',
        ];
        $csv = "name,,email,custom_field\nJane Doe,ignored,jane@example.com,alpha";

        $result = $this->subject->rearrangeCsvValues(
            $this->subject->getCsvValues($csv),
            self::DEFAULT_FIELD_LIST
        );

        self::assertSame([
            ['name' => 'Jane Doe', 'email' => 'jane@example.com', 'custom_field' => 'alpha'],
        ], $result);
    }

    #[Test]
    public function rearrangeCsvValuesHandlesEmptyInputBlankLinesAndShortRows(): void
    {
        self::assertSame([], $this->subject->rearrangeCsvValues([], self::DEFAULT_FIELD_LIST));

        $lines = [
            ['Jane Doe'],
            [],
            [null],
            [''],
            ['John Smith', 'john@example.com'],
        ];

        $result = $this->subject->rearrangeCsvValues($lines, self::DEFAULT_FIELD_LIST);

        self::assertSame([
            ['name' => 'Jane Doe', 'email' => ''],
            ['name' => 'John Smith', 'email' => 'john@example.com'],
        ], $result);
    }

    #[Test]
    public function getCsvValuesSupportsCommaAndTabSeparators(): void
    {
        self::assertSame(
            [['Jane Doe', 'jane@example.com'], ['John Smith', 'john@example.com']],
            $this->subject->getCsvValues("Jane Doe,jane@example.com\nJohn Smith,john@example.com")
        );

        self::assertSame(
            [['Jane Doe', 'jane@example.com'], ['John Smith', 'john@example.com']],
            $this->subject->getCsvValues("Jane Doe\tjane@example.com\nJohn Smith\tjohn@example.com", 'tab')
        );
    }
}

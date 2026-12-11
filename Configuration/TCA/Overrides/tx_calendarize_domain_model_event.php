<?php

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

if (isset($GLOBALS['TCA']['tx_calendarize_domain_model_event']['columns'])) {
    $columns = [
        'protected' => [
            'label' => 'Nicht löschen',
            'config' => [
                'type' => 'check',
                'default' => 0,
                'items' => [
                    [
                        'label' => 'Nicht löschen',
                        'value' => '1'
                    ],
                ],
            ],
        ],
    ];

    // Add new fields to table:
    ExtensionManagementUtility::addTCAcolumns('tx_calendarize_domain_model_event', $columns);

    /**
     * Add new fields to palette access
     */
    $GLOBALS['TCA']['tx_calendarize_domain_model_event']['palettes']['access']['showitem'] =
        $GLOBALS['TCA']['tx_calendarize_domain_model_event']['palettes']['access']['showitem']
        . ',--linebreak--,' . implode(',', array_keys($columns));
}

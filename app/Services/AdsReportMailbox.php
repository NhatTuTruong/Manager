<?php

namespace App\Services;

use App\Models\GmailAccount;

interface AdsReportMailbox
{
    /**
     * @return list<array{filename: string, contents: string}>
     */
    public function fetchReportCsvs(GmailAccount $account): array;
}

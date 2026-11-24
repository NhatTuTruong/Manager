<?php

namespace App\Services;

use App\Models\GmailAccount;
use RuntimeException;

class GmailAdsReportMailbox implements AdsReportMailbox
{
    /**
     * @return list<array{filename: string, contents: string}>
     */
    public function fetchReportCsvs(GmailAccount $account): array
    {
        if (! function_exists('imap_open')) {
            throw new RuntimeException('Máy chủ chưa bật PHP IMAP, không đọc được hộp thư Gmail.');
        }

        $mailbox = '{imap.gmail.com:993/imap/ssl}INBOX';
        $inbox = @imap_open($mailbox, $account->email, (string) $account->app_password);

        if ($inbox === false) {
            $inbox = @imap_open('{imap.gmail.com:993/imap/ssl/novalidate-cert}INBOX', $account->email, (string) $account->app_password);
        }

        if ($inbox === false) {
            throw new RuntimeException('Không đăng nhập IMAP Gmail: '.trim(imap_last_error() ?: 'kiểm tra mật khẩu ứng dụng và IMAP.'));
        }

        try {
            $since = now()->subDays(14)->format('d-M-Y');
            $uids = imap_search($inbox, 'SINCE "'.$since.'"', SE_UID) ?: [];
            $lastUid = (int) ($account->ads_imap_last_uid ?? 0);
            $reports = [];
            $maxUid = $lastUid;

            foreach ($uids as $uid) {
                $uid = (int) $uid;

                if ($uid <= $lastUid) {
                    continue;
                }

                $overview = imap_fetch_overview($inbox, (string) $uid, FT_UID)[0] ?? null;
                $from = strtolower((string) ($overview->from ?? ''));
                $subject = strtolower((string) ($overview->subject ?? ''));

                if (! $this->looksLikeAdsReport($from, $subject)) {
                    $maxUid = max($maxUid, $uid);

                    continue;
                }

                foreach ($this->csvAttachments($inbox, $uid) as $file) {
                    $reports[] = $file;
                }

                $maxUid = max($maxUid, $uid);
            }

            if ($maxUid > $lastUid) {
                $account->forceFill(['ads_imap_last_uid' => $maxUid])->save();
            }

            return $reports;
        } finally {
            imap_close($inbox);
        }
    }

    private function looksLikeAdsReport(string $from, string $subject): bool
    {
        $haystack = $from.' '.$subject;

        return str_contains($haystack, 'google')
            || str_contains($haystack, 'ads')
            || str_contains($subject, 'campaign')
            || str_contains($subject, 'chiến dịch')
            || str_contains($subject, 'báo cáo');
    }

    /**
     * @return list<array{filename: string, contents: string}>
     */
    private function csvAttachments($inbox, int $uid): array
    {
        $structure = imap_fetchstructure($inbox, $uid, FT_UID);

        if (! $structure) {
            return [];
        }

        $files = [];
        $this->walkParts($inbox, $uid, $structure, '', $files);

        return $files;
    }

    /**
     * @param  list<array{filename: string, contents: string}>  $files
     */
    private function walkParts($inbox, int $uid, object $part, string $section, array &$files): void
    {
        $filename = $this->partFilename($part);
        $lowerName = strtolower($filename);
        $subtype = strtolower((string) ($part->subtype ?? ''));
        $isReport = str_ends_with($lowerName, '.xlsx')
            || str_ends_with($lowerName, '.xls')
            || str_ends_with($lowerName, '.csv')
            || in_array($subtype, ['csv', 'spreadsheetml', 'vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true);

        if ($isReport) {
            $body = imap_fetchbody($inbox, $uid, $section !== '' ? $section : '1', FT_UID);
            $extension = str_ends_with($lowerName, '.xlsx') || str_contains($subtype, 'sheet') ? 'xlsx' : 'csv';
            $files[] = [
                'filename' => $filename !== '' ? $filename : 'google-ads.'.$extension,
                'contents' => $this->decodePart($body, (int) ($part->encoding ?? 0)),
            ];
        }

        if (empty($part->parts) || ! is_array($part->parts)) {
            return;
        }

        foreach ($part->parts as $index => $child) {
            $childSection = $section === '' ? (string) ($index + 1) : $section.'.'.($index + 1);
            $this->walkParts($inbox, $uid, $child, $childSection, $files);
        }
    }

    private function partFilename(object $part): string
    {
        foreach ([$part->dparameters ?? [], $part->parameters ?? []] as $params) {
            foreach ($params as $param) {
                if (in_array(strtolower((string) ($param->attribute ?? '')), ['filename', 'name'], true)) {
                    return (string) $param->value;
                }
            }
        }

        return '';
    }

    private function decodePart(string $body, int $encoding): string
    {
        return match ($encoding) {
            3 => base64_decode($body, true) ?: $body,
            4 => quoted_printable_decode($body),
            default => $body,
        };
    }
}

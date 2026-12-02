<?php

namespace App\Support;

/**
 * Builds the Google Ads Script that pushes daily campaign performance to this app.
 */
class GoogleAdsScript
{
    public const SYNC_DAYS = 60;

    public const CHUNK_SIZE = 5000;

    public const CAMPAIGN_CHUNK_SIZE = 1000;

    public static function render(string $endpoint, string $secret): string
    {
        return strtr(self::TEMPLATE, [
            '__ENDPOINT__' => json_encode($endpoint, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            '__SECRET__' => json_encode($secret, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            '__DAYS__' => (string) self::SYNC_DAYS,
            '__CHUNK__' => (string) self::CHUNK_SIZE,
            '__CAMPAIGN_CHUNK__' => (string) self::CAMPAIGN_CHUNK_SIZE,
        ]);
    }

    private const TEMPLATE = <<<'JS'
/**
 * AffManager - đẩy chi phí Campaign Google Ads về web.
 * Chạy được ở tài khoản thường và tài khoản MCC (tự duyệt các tài khoản con).
 */
var ENDPOINT = __ENDPOINT__;
var SECRET = __SECRET__;
var DAYS = __DAYS__;
var CHUNK = __CHUNK__;
var CAMPAIGN_CHUNK = __CAMPAIGN_CHUNK__;

function main() {
  var accounts = null;
  try {
    accounts = AdsManagerApp.accounts().get();
  } catch (e) {
    accounts = null;
  }

  if (!accounts) {
    pushCurrentAccount();
    return;
  }

  while (accounts.hasNext()) {
    var account = accounts.next();
    AdsManagerApp.select(account);
    try {
      pushCurrentAccount();
    } catch (e) {
      Logger.log('Lỗi tài khoản ' + account.getCustomerId() + ': ' + e);
    }
  }
}

function pushCurrentAccount() {
  var account = AdsApp.currentAccount();
  var tz = account.getTimeZone();
  var to = Utilities.formatDate(new Date(), tz, 'yyyy-MM-dd');
  var from = Utilities.formatDate(new Date(Date.now() - (DAYS - 1) * 86400000), tz, 'yyyy-MM-dd');

  var query =
    'SELECT campaign.id, campaign.name, campaign.status, segments.date, ' +
    'metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value ' +
    'FROM campaign ' +
    "WHERE segments.date BETWEEN '" + from + "' AND '" + to + "'";

  var campaigns = [];
  var campaignResult = AdsApp.search(
    "SELECT campaign.id, campaign.name, campaign.status, campaign_budget.amount_micros FROM campaign WHERE campaign.status != 'REMOVED'"
  );
  while (campaignResult.hasNext()) {
    var row = campaignResult.next();
    var c = row.campaign;
    var budget = row.campaignBudget || {};
    campaigns.push({
      id: String(c.id),
      name: c.name,
      status: c.status,
      budgetMicros: Number(budget.amountMicros || 0)
    });
  }

  var rows = [];
  var statCampaigns = {};
  var result = AdsApp.search(query);
  while (result.hasNext()) {
    var r = result.next();
    var m = r.metrics || {};
    statCampaigns[String(r.campaign.id)] = true;
    rows.push({
      campaign: { id: String(r.campaign.id), name: r.campaign.name, status: r.campaign.status },
      segments: { date: r.segments.date },
      metrics: {
        impressions: Number(m.impressions || 0),
        clicks: Number(m.clicks || 0),
        costMicros: Number(m.costMicros || 0),
        conversions: Number(m.conversions || 0),
        conversionsValue: Number(m.conversionsValue || 0)
      }
    });
  }

  Logger.log(
    account.getCustomerId() + ': ' + campaigns.length + ' chiến dịch, ' +
    Object.keys(statCampaigns).length + ' chiến dịch có số liệu, ' + rows.length + ' dòng (' + from + ' → ' + to + ')'
  );

  for (var i = 0; i < campaigns.length || i === 0; i += CAMPAIGN_CHUNK) {
    send(account, campaigns.slice(i, i + CAMPAIGN_CHUNK), []);
  }

  for (var i = 0; i < rows.length || i === 0; i += CHUNK) {
    send(account, [], rows.slice(i, i + CHUNK));
  }
}

function send(account, campaigns, rows) {
  var response = UrlFetchApp.fetch(ENDPOINT, {
    method: 'post',
    contentType: 'application/json',
    headers: { 'X-Api-Secret': SECRET, 'Accept': 'application/json' },
    payload: JSON.stringify({
      customer_id: account.getCustomerId(),
      account_name: account.getName(),
      currency: account.getCurrencyCode(),
      campaigns: campaigns,
      rows: rows
    }),
    muteHttpExceptions: true
  });

  Logger.log(account.getCustomerId() + ' → ' + response.getResponseCode() + ' ' + response.getContentText());
}
JS;
}

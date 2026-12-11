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
 * AffManager - đẩy chi phí Campaign và từ khóa Google Ads về web.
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

  var keywords = collectKeywords(from, to);

  Logger.log(
    account.getCustomerId() + ': ' + campaigns.length + ' chiến dịch, ' +
    Object.keys(statCampaigns).length + ' chiến dịch có số liệu, ' + rows.length + ' dòng, ' +
    keywords.length + ' từ khóa (' + from + ' → ' + to + ')'
  );

  for (var i = 0; i < campaigns.length || i === 0; i += CAMPAIGN_CHUNK) {
    send(account, campaigns.slice(i, i + CAMPAIGN_CHUNK), [], [], false, from, to);
  }

  for (var i = 0; i < rows.length || i === 0; i += CHUNK) {
    send(account, [], rows.slice(i, i + CHUNK), [], false, from, to);
  }

  if (keywords.length === 0) {
    send(account, [], [], [], true, from, to);
  } else {
    for (var i = 0; i < keywords.length; i += CHUNK) {
      send(account, [], [], keywords.slice(i, i + CHUNK), i === 0, from, to);
    }
  }
}

function collectKeywords(from, to) {
  var keywords = [];
  var query =
    'SELECT campaign.id, ad_group.name, ad_group_criterion.keyword.text, ' +
    'ad_group_criterion.keyword.match_type, metrics.average_cpc, metrics.impressions, metrics.clicks ' +
    'FROM keyword_view ' +
    "WHERE segments.date BETWEEN '" + from + "' AND '" + to + "' " +
    "AND ad_group_criterion.status != 'REMOVED' " +
    'AND ad_group_criterion.negative = FALSE';

  try {
    var result = AdsApp.search(query);
    while (result.hasNext()) {
      var r = result.next();
      var criterion = r.adGroupCriterion || {};
      var kw = criterion.keyword || {};
      if (!kw.text) {
        continue;
      }
      var metrics = r.metrics || {};
      var plainMetrics = {};
      try {
        plainMetrics = (JSON.parse(JSON.stringify(r)).metrics) || {};
      } catch (ignore) {}
      keywords.push({
        campaignId: String(r.campaign.id),
        adGroup: (r.adGroup && r.adGroup.name) || '',
        text: kw.text,
        matchType: kw.matchType || '',
        averageCpcMicros: Number(metrics.averageCpc || plainMetrics.averageCpc || 0),
        impressions: Number(metrics.impressions || plainMetrics.impressions || 0),
        clicks: Number(metrics.clicks || plainMetrics.clicks || 0)
      });
    }
  } catch (e) {
    Logger.log('Không lấy được từ khóa: ' + e);
  }

  return fillImpressions(keywords, from, to);
}

function fillImpressions(keywords, from, to) {
  var missing = false;
  for (var i = 0; i < keywords.length; i++) {
    if (keywords[i].clicks > 0 && !keywords[i].impressions) {
      missing = true;
      break;
    }
  }
  if (!missing) {
    return keywords;
  }

  var during = String(from).replace(/-/g, '') + ',' + String(to).replace(/-/g, '');
  var query =
    'SELECT CampaignId, AdGroupName, Criteria, KeywordMatchType, Impressions ' +
    'FROM KEYWORDS_PERFORMANCE_REPORT ' +
    'WHERE Status != REMOVED AND IsNegative = FALSE ' +
    'DURING ' + during;

  try {
    var rows = AdsApp.report(query).rows();
    var lookup = {};
    while (rows.hasNext()) {
      var row = rows.next();
      lookup[impressionKey(row['CampaignId'], row['AdGroupName'], row['Criteria'], row['KeywordMatchType'])] =
        parseReportNumber(row['Impressions']);
    }
    for (var i = 0; i < keywords.length; i++) {
      var keyword = keywords[i];
      var impressions = lookup[impressionKey(keyword.campaignId, keyword.adGroup, keyword.text, keyword.matchType)];
      if (impressions) {
        keyword.impressions = impressions;
      }
    }
  } catch (e) {
    Logger.log('Không lấy được lượt hiển thị: ' + e);
  }

  return keywords;
}

function impressionKey(campaignId, adGroup, text, matchType) {
  return String(campaignId || '').replace(/\D/g, '') + '\n' +
    String(adGroup || '').replace(/^\s+|\s+$/g, '') + '\n' +
    String(text || '').replace(/^\s+|\s+$/g, '') + '\n' +
    normalizeMatch(matchType);
}

function normalizeMatch(value) {
  var text = String(value || '').toLowerCase();
  if (text.indexOf('exact') !== -1) return 'EXACT';
  if (text.indexOf('phrase') !== -1) return 'PHRASE';
  if (text.indexOf('broad') !== -1) return 'BROAD';
  return String(value || '').toUpperCase();
}

function parseReportNumber(value) {
  var number = Number(String(value || '').replace(/[^0-9.-]/g, ''));
  return isNaN(number) ? 0 : number;
}

function send(account, campaigns, rows, keywords, resetKeywords, from, to) {
  var response = UrlFetchApp.fetch(ENDPOINT, {
    method: 'post',
    contentType: 'application/json',
    headers: { 'X-Api-Secret': SECRET, 'Accept': 'application/json' },
    payload: JSON.stringify({
      customer_id: account.getCustomerId(),
      account_name: account.getName(),
      currency: account.getCurrencyCode(),
      campaigns: campaigns,
      rows: rows,
      keywords: keywords || [],
      reset_keywords: resetKeywords === true,
      period_from: from || null,
      period_to: to || null
    }),
    muteHttpExceptions: true
  });

  Logger.log(account.getCustomerId() + ' → ' + response.getResponseCode() + ' ' + response.getContentText());
}
JS;
}

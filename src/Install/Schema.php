<?php
namespace WCPP\Install;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public static function tables(): array {
		global $wpdb;
		$p = $wpdb->prefix . 'wcpp_';
		return array(
			'partners'       => $p . 'partners',
			'referrals'      => $p . 'referrals',
			'commissions'    => $p . 'commissions',
			'customer_links' => $p . 'customer_links',
			'clicks'         => $p . 'clicks',
			'payouts'        => $p . 'payouts',
			'audit_log'      => $p . 'audit_log',
		);
	}

	public static function table( string $key ): string {
		return self::tables()[ $key ];
	}

	/** dbDelta-compatible CREATE TABLE statements. */
	public static function sql(): array {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$t = self::tables();

		return array(
			"CREATE TABLE {$t['partners']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NULL,
  code varchar(32) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  rate_direct decimal(7,4) NULL,
  rate_override decimal(7,4) NULL,
  join_method varchar(20) NOT NULL DEFAULT 'application',
  application longtext NULL,
  payout_details longtext NULL,
  note text NULL,
  created_at datetime NOT NULL,
  approved_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id),
  UNIQUE KEY code (code),
  KEY parent_id (parent_id),
  KEY status (status)
) $c;",
			"CREATE TABLE {$t['referrals']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  partner_id bigint(20) unsigned NULL,
  buyer_partner_id bigint(20) unsigned NULL,
  customer_user_id bigint(20) unsigned NULL,
  customer_email_hash char(64) NULL,
  method varchar(20) NOT NULL,
  order_total decimal(19,4) NOT NULL DEFAULT 0,
  base_amount decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_id (order_id),
  KEY partner_id (partner_id),
  KEY buyer_partner_id (buyer_partner_id),
  KEY created_at (created_at)
) $c;",
			"CREATE TABLE {$t['commissions']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  referral_id bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  partner_id bigint(20) unsigned NOT NULL,
  parent_commission_id bigint(20) unsigned NULL,
  level tinyint(1) NOT NULL DEFAULT 0,
  type varchar(20) NOT NULL,
  base_amount decimal(19,4) NOT NULL DEFAULT 0,
  rate decimal(7,4) NOT NULL DEFAULT 0,
  original_amount decimal(19,4) NOT NULL DEFAULT 0,
  amount decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  approve_after datetime NULL,
  payout_id bigint(20) unsigned NULL,
  note varchar(255) NULL,
  flags varchar(255) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY partner_status (partner_id,status),
  KEY order_id (order_id),
  KEY referral_id (referral_id),
  KEY payout_id (payout_id),
  KEY created_at (created_at)
) $c;",
			"CREATE TABLE {$t['customer_links']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  partner_id bigint(20) unsigned NOT NULL,
  customer_user_id bigint(20) unsigned NULL,
  customer_email_hash char(64) NOT NULL,
  first_order_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY customer_email_hash (customer_email_hash),
  KEY customer_user_id (customer_user_id),
  KEY partner_id (partner_id)
) $c;",
			"CREATE TABLE {$t['clicks']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  partner_id bigint(20) unsigned NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'ref',
  landing_url varchar(255) NULL,
  referrer varchar(255) NULL,
  ip_hash char(64) NULL,
  converted_order_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY partner_created (partner_id,created_at)
) $c;",
			"CREATE TABLE {$t['payouts']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  partner_id bigint(20) unsigned NOT NULL,
  amount decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL,
  method varchar(20) NOT NULL DEFAULT 'bank',
  reference varchar(64) NULL,
  status varchar(20) NOT NULL DEFAULT 'paid',
  batch_id varchar(32) NULL,
  recorded_by bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  paid_at datetime NULL,
  PRIMARY KEY  (id),
  KEY partner_id (partner_id),
  KEY batch_id (batch_id)
) $c;",
			"CREATE TABLE {$t['audit_log']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  action varchar(40) NOT NULL,
  before_json longtext NULL,
  after_json longtext NULL,
  user_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY object (object_type,object_id)
) $c;",
		);
	}
}

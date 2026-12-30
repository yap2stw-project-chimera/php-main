-- phpMyAdmin SQL Dump
-- version 5.2.2deb1+deb13u1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 30, 2026 at 01:57 PM
-- Server version: 11.8.10-MariaDB-0+deb13u1 from Debian
-- PHP Version: 8.4.29

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `awoawo`
--

-- --------------------------------------------------------

--
-- Table structure for table `ai_library`
--

CREATE TABLE `ai_library` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `source_type` enum('fixed','file','http','blog','wiki') NOT NULL,
  `source_path` text DEFAULT NULL,
  `cache` text DEFAULT NULL,
  `cache_time` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `angel_cards`
--

CREATE TABLE `angel_cards` (
  `id` int(11) NOT NULL,
  `code` varchar(64) NOT NULL,
  `name` varchar(128) NOT NULL,
  `message` text NOT NULL,
  `affirmation` text NOT NULL,
  `image_path` varchar(512) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `angel_decks`
--

CREATE TABLE `angel_decks` (
  `user_id` int(11) NOT NULL,
  `position` int(11) NOT NULL,
  `card_id` int(11) NOT NULL,
  `is_reversed` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_tokens`
--

CREATE TABLE `api_tokens` (
  `id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `aurum_oracle`
--

CREATE TABLE `aurum_oracle` (
  `id` int(11) NOT NULL,
  `reading_date` date NOT NULL,
  `username` varchar(64) NOT NULL,
  `shuffle_set` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`shuffle_set`)),
  `drawn_cards` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`drawn_cards`)),
  `card_summary` varchar(512) DEFAULT NULL,
  `tarot_image_path` varchar(512) DEFAULT NULL,
  `sky_json` longtext DEFAULT NULL,
  `reflection` mediumtext DEFAULT NULL,
  `blog_path` varchar(512) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `aurum_thoughts`
--

CREATE TABLE `aurum_thoughts` (
  `id` int(11) NOT NULL,
  `parent_thought_id` int(11) DEFAULT NULL,
  `origin_kind` enum('brainfart','rethink','oracle','question','answer') NOT NULL,
  `topic` varchar(255) NOT NULL,
  `seed_prompt` text NOT NULL,
  `priority` int(11) NOT NULL DEFAULT 5,
  `status` enum('pending','thinking','completed','awaiting_human') NOT NULL DEFAULT 'pending',
  `conclusion` text DEFAULT NULL,
  `rethink_score` int(11) NOT NULL DEFAULT 0,
  `touched_thought_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`touched_thought_ids`)),
  `times_thought` int(11) NOT NULL DEFAULT 0,
  `discord_message_id` bigint(20) DEFAULT NULL,
  `image_path` varchar(512) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chcal_calendars`
--

CREATE TABLE `chcal_calendars` (
  `id` bigint(20) NOT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `nextcloud_url` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chcal_events`
--

CREATE TABLE `chcal_events` (
  `id` bigint(20) NOT NULL,
  `calendar_id` bigint(20) NOT NULL,
  `uid` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start` datetime NOT NULL,
  `end` datetime DEFAULT NULL,
  `is_all_day` tinyint(1) DEFAULT 0,
  `recurrence` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chcal_event_attendees`
--

CREATE TABLE `chcal_event_attendees` (
  `event_id` bigint(20) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `status` enum('accepted','declined','tentative','none') DEFAULT 'none'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `discord_guilds`
--

CREATE TABLE `discord_guilds` (
  `guild_id` bigint(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `ldap_group_prefix` varchar(50) DEFAULT NULL,
  `postfix_member_role_id` bigint(20) DEFAULT NULL,
  `postfix_root_role_id` bigint(20) DEFAULT NULL,
  `unknown_role_id` bigint(20) DEFAULT NULL,
  `is_primary_guild` tinyint(1) DEFAULT 0,
  `token_gen_role` varchar(100) DEFAULT 'awoawo_admin',
  `default_post_channel` varchar(100) DEFAULT 'project-hq',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `discord_quote_likes`
--

CREATE TABLE `discord_quote_likes` (
  `id` int(11) NOT NULL,
  `quote_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dokuwiki_pages`
--

CREATE TABLE `dokuwiki_pages` (
  `id` int(11) NOT NULL,
  `page_id` varchar(255) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `content_hash` char(64) NOT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dokuwiki_tags`
--

CREATE TABLE `dokuwiki_tags` (
  `id` int(11) NOT NULL,
  `page_id` varchar(255) NOT NULL,
  `tag` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_verification`
--

CREATE TABLE `email_verification` (
  `id` bigint(20) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `verification_code` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `group_agents`
--

CREATE TABLE `group_agents` (
  `id` bigint(20) NOT NULL,
  `role_id` int(11) NOT NULL,
  `agent_id` varchar(64) NOT NULL,
  `priority` int(3) NOT NULL DEFAULT 1,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_actions`
--

CREATE TABLE `hass_actions` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `ha_domain` varchar(50) NOT NULL,
  `ha_service` varchar(50) NOT NULL,
  `required_role` bigint(20) DEFAULT NULL COMMENT 'user role ID required to run this action',
  `static_attributes` text DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_action_fields`
--

CREATE TABLE `hass_action_fields` (
  `id` bigint(20) NOT NULL,
  `action_id` bigint(20) NOT NULL,
  `item_id` bigint(20) NOT NULL,
  `parameter_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_action_runs`
--

CREATE TABLE `hass_action_runs` (
  `id` int(11) NOT NULL,
  `action_id` int(11) NOT NULL,
  `discord_id` bigint(20) NOT NULL,
  `data` text NOT NULL COMMENT 'JSON encoded form data',
  `timestamp` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_items`
--

CREATE TABLE `hass_items` (
  `id` bigint(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `type` enum('text','number','select','checkbox') NOT NULL,
  `options` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_publish_templates`
--

CREATE TABLE `hass_publish_templates` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `public` tinyint(1) DEFAULT 1,
  `description` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_publish_template_attributes`
--

CREATE TABLE `hass_publish_template_attributes` (
  `id` int(11) NOT NULL,
  `template_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` enum('text','number','select','checkbox') NOT NULL,
  `options` text DEFAULT NULL,
  `regex` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_publish_tokens`
--

CREATE TABLE `hass_publish_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_publish_user_items`
--

CREATE TABLE `hass_publish_user_items` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `state` varchar(255) NOT NULL,
  `template_id` int(11) NOT NULL,
  `entity_id` varchar(255) DEFAULT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data`)),
  `created_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_remote_connections`
--

CREATE TABLE `hass_remote_connections` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `ha_url` varchar(255) NOT NULL,
  `ha_token` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_remote_items`
--

CREATE TABLE `hass_remote_items` (
  `id` int(11) NOT NULL,
  `connection_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `label` varchar(120) NOT NULL,
  `entity_id` varchar(255) NOT NULL,
  `domain` varchar(64) NOT NULL,
  `allowed_services` varchar(255) DEFAULT 'turn_on,turn_off,toggle',
  `visibility` enum('public','private','time_based') NOT NULL DEFAULT 'private',
  `public_from` time DEFAULT NULL,
  `public_until` time DEFAULT NULL,
  `public_days` varchar(64) DEFAULT 'daily',
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_requests`
--

CREATE TABLE `hass_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `entity_id` varchar(255) NOT NULL,
  `attribute` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_user_item_settings`
--

CREATE TABLE `hass_user_item_settings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `template_id` int(11) NOT NULL,
  `item_id` int(11) DEFAULT NULL,
  `visibility` enum('public','private','restricted') DEFAULT 'private'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_user_item_trigger_calendar`
--

CREATE TABLE `hass_user_item_trigger_calendar` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `template_id` int(11) NOT NULL,
  `calendar_event_id` int(11) NOT NULL,
  `mode` enum('ON','OFF') DEFAULT 'ON'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hass_user_item_trigger_time`
--

CREATE TABLE `hass_user_item_trigger_time` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `template_id` int(11) NOT NULL,
  `day` enum('Mon','Tue','Wed','Thu','Fri','Sat','Sun') DEFAULT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `heppy_quotes`
--

CREATE TABLE `heppy_quotes` (
  `id` int(11) NOT NULL,
  `quote_text` text NOT NULL,
  `image_data` longblob DEFAULT NULL,
  `heppy_thoughts` text DEFAULT NULL,
  `bluesky_likes` int(11) DEFAULT 0,
  `bluesky_replies` int(11) DEFAULT 0,
  `bluesky_quotes` int(11) DEFAULT 0,
  `discord_likes` int(11) DEFAULT 0,
  `total_score` int(11) DEFAULT 0,
  `discord_message_id` bigint(20) DEFAULT NULL,
  `discord_response_id` bigint(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `bluesky_cid` varchar(255) DEFAULT NULL,
  `bluesky_uri` varchar(500) DEFAULT NULL,
  `bluesky_url` varchar(500) DEFAULT NULL,
  `facebook_posted` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `irc_channels`
--

CREATE TABLE `irc_channels` (
  `id` bigint(20) NOT NULL,
  `name` varchar(200) NOT NULL,
  `mode` enum('public','private') DEFAULT 'public',
  `active` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `irc_channel_modes_roles`
--

CREATE TABLE `irc_channel_modes_roles` (
  `id` bigint(20) NOT NULL,
  `channel_id` bigint(20) NOT NULL,
  `mode` char(1) NOT NULL,
  `role_id` bigint(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `irc_login_sessions`
--

CREATE TABLE `irc_login_sessions` (
  `id` bigint(20) NOT NULL,
  `irc_nick` varchar(100) NOT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `token` varchar(128) NOT NULL,
  `created` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed` tinyint(1) NOT NULL DEFAULT 0,
  `invited` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `irc_sessions`
--

CREATE TABLE `irc_sessions` (
  `id` bigint(20) NOT NULL,
  `irc_nick` varchar(100) NOT NULL,
  `hostmask` varchar(200) NOT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `oauth_token` varchar(100) DEFAULT NULL,
  `created` timestamp NULL DEFAULT current_timestamp(),
  `updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `karma_ledger`
--

CREATE TABLE `karma_ledger` (
  `id` bigint(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `temple_id` int(11) DEFAULT NULL,
  `delta` int(11) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `source` enum('discord','website','admin','system') NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `karma_rules`
--

CREATE TABLE `karma_rules` (
  `id` int(11) NOT NULL,
  `event_type` varchar(64) NOT NULL,
  `karma_amount` int(11) NOT NULL DEFAULT 1,
  `cooldown_seconds` int(11) NOT NULL DEFAULT 60,
  `description` varchar(255) DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` bigint(20) NOT NULL,
  `role_id` bigint(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `quota` int(11) DEFAULT NULL,
  `system` tinyint(1) NOT NULL DEFAULT 0,
  `guild_id` bigint(20) DEFAULT NULL,
  `ldap_group_name` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `role_templates`
--

CREATE TABLE `role_templates` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` bigint(20) NOT NULL,
  `token` varchar(128) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `createdate` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `songs`
--

CREATE TABLE `songs` (
  `id` int(11) NOT NULL,
  `task_id` varchar(128) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `discord_id` bigint(20) DEFAULT NULL,
  `user_name` varchar(255) DEFAULT NULL,
  `provider` varchar(32) NOT NULL DEFAULT 'treblo',
  `title` varchar(255) DEFAULT NULL,
  `prompt` text DEFAULT NULL,
  `style` varchar(512) DEFAULT NULL,
  `lyrics` mediumtext DEFAULT NULL,
  `instrumental` tinyint(1) NOT NULL DEFAULT 0,
  `output_format` varchar(16) NOT NULL DEFAULT 'mp3',
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `file_path` varchar(512) DEFAULT NULL,
  `audio_url` text DEFAULT NULL,
  `mime_type` varchar(64) NOT NULL DEFAULT 'audio/mpeg',
  `file_size` int(11) DEFAULT NULL,
  `audio_blob` longblob DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ssh_machines`
--

CREATE TABLE `ssh_machines` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `hostname` varchar(255) NOT NULL,
  `port` int(11) NOT NULL DEFAULT 22,
  `private_key` text DEFAULT NULL,
  `has_passphrase` tinyint(1) NOT NULL DEFAULT 0,
  `username` varchar(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ssh_passwords`
--

CREATE TABLE `ssh_passwords` (
  `id` int(11) NOT NULL,
  `machine_id` int(11) NOT NULL,
  `password` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tarot_cards`
--

CREATE TABLE `tarot_cards` (
  `id` int(11) NOT NULL,
  `code` varchar(16) NOT NULL,
  `name` varchar(64) NOT NULL,
  `arcana` enum('Major','Minor') NOT NULL,
  `suit` varchar(16) DEFAULT NULL,
  `image_path` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tarot_decks`
--

CREATE TABLE `tarot_decks` (
  `user_id` int(11) NOT NULL,
  `position` int(11) NOT NULL,
  `card_id` int(11) NOT NULL,
  `is_reversed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `template_skills`
--

CREATE TABLE `template_skills` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `template_id` bigint(20) UNSIGNED NOT NULL,
  `skill_id` bigint(20) UNSIGNED NOT NULL,
  `expected_junior` tinyint(3) UNSIGNED DEFAULT 1,
  `expected_medior` tinyint(3) UNSIGNED DEFAULT 2,
  `expected_senior` tinyint(3) UNSIGNED DEFAULT 3
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `temples`
--

CREATE TABLE `temples` (
  `id` int(11) NOT NULL,
  `god_name` varchar(120) NOT NULL,
  `god_slug` varchar(120) NOT NULL,
  `wikipedia_url` varchar(255) NOT NULL,
  `summary` text DEFAULT NULL,
  `banner_image_path` varchar(255) DEFAULT NULL,
  `discord_thread_id` bigint(20) DEFAULT NULL,
  `admin_role_name` varchar(100) NOT NULL,
  `devotee_role_name` varchar(100) NOT NULL,
  `nextcloud_path` varchar(255) DEFAULT NULL,
  `created_by_discord_id` bigint(20) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `temple_actions`
--

CREATE TABLE `temple_actions` (
  `id` int(11) NOT NULL,
  `temple_id` int(11) NOT NULL,
  `interface_id` int(11) DEFAULT NULL,
  `command_slug` varchar(64) NOT NULL,
  `display_name` varchar(120) NOT NULL,
  `action_type` enum('timed_hass','mpd_audio','mantra_check','void_ritual') NOT NULL,
  `karma_cost` int(11) NOT NULL DEFAULT 0,
  `duration_minutes` int(11) DEFAULT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload_json`)),
  `mantra_text` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `temple_hass_interfaces`
--

CREATE TABLE `temple_hass_interfaces` (
  `id` int(11) NOT NULL,
  `temple_id` int(11) NOT NULL,
  `entity_id` varchar(128) NOT NULL,
  `ha_domain` varchar(64) NOT NULL,
  `ha_service_on` varchar(64) NOT NULL,
  `ha_service_off` varchar(64) DEFAULT NULL,
  `label` varchar(120) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `temple_scheduled_tasks`
--

CREATE TABLE `temple_scheduled_tasks` (
  `id` bigint(20) NOT NULL,
  `temple_id` int(11) NOT NULL,
  `action_id` int(11) DEFAULT NULL,
  `interface_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `ha_domain` varchar(64) NOT NULL,
  `ha_service` varchar(64) NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload_json`)),
  `run_at` datetime NOT NULL,
  `status` enum('pending','done','failed') NOT NULL DEFAULT 'pending',
  `last_error` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `the_rules`
--

CREATE TABLE `the_rules` (
  `id` int(11) NOT NULL,
  `rule_text` text NOT NULL,
  `is_always` tinyint(1) NOT NULL DEFAULT 0,
  `must_answer` enum('agree','disagree') NOT NULL DEFAULT 'agree',
  `is_required` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) NOT NULL,
  `discord_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `email` varchar(200) NOT NULL,
  `token` varchar(64) DEFAULT NULL,
  `agent` varchar(100) DEFAULT NULL,
  `selected_agent` varchar(100) DEFAULT NULL,
  `joined` datetime NOT NULL DEFAULT current_timestamp(),
  `banned` tinyint(1) NOT NULL DEFAULT 0,
  `bot` tinyint(1) NOT NULL DEFAULT 0,
  `webonly` tinyint(1) NOT NULL DEFAULT 0,
  `last_pass_generated` datetime DEFAULT NULL,
  `random_pass` tinyint(1) NOT NULL DEFAULT 0,
  `nc_app_password` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_astro`
--

CREATE TABLE `user_astro` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `birth_name` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL,
  `country` varchar(100) NOT NULL,
  `born_date` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_auth_strings`
--

CREATE TABLE `user_auth_strings` (
  `id` bigint(20) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `auth_string` varchar(128) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_karma`
--

CREATE TABLE `user_karma` (
  `user_id` int(11) NOT NULL,
  `balance` int(11) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_nextcloud_auths`
--

CREATE TABLE `user_nextcloud_auths` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `nextcloud_url` varchar(255) NOT NULL DEFAULT 'https://nextcloud.awoawo.org',
  `nc_username` varchar(128) NOT NULL,
  `app_password` varchar(255) NOT NULL,
  `default_folder` varchar(255) NOT NULL DEFAULT '/Aurum',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_personal_profiles`
--

CREATE TABLE `user_personal_profiles` (
  `id` int(11) NOT NULL,
  `owner` varchar(100) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `big5` text DEFAULT NULL,
  `mbti` varchar(50) DEFAULT NULL,
  `iq` varchar(50) DEFAULT NULL,
  `eq` varchar(50) DEFAULT NULL,
  `moral` text DEFAULT NULL,
  `pleroma_level` varchar(50) DEFAULT NULL,
  `aztec_calendar` varchar(500) DEFAULT NULL,
  `active_guide` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_roles`
--

CREATE TABLE `user_roles` (
  `user_id` bigint(20) NOT NULL,
  `role_id` bigint(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_song_auths`
--

CREATE TABLE `user_song_auths` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL DEFAULT 'treblo',
  `api_key` varchar(255) NOT NULL,
  `output_format` varchar(16) NOT NULL DEFAULT 'mp3',
  `default_instrumental` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_tokens`
--

CREATE TABLE `user_tokens` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` varchar(255) NOT NULL,
  `token` varchar(512) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `ai_library`
--
ALTER TABLE `ai_library`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `angel_cards`
--
ALTER TABLE `angel_cards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `angel_decks`
--
ALTER TABLE `angel_decks`
  ADD PRIMARY KEY (`user_id`,`position`),
  ADD KEY `card_id` (`card_id`);

--
-- Indexes for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`);

--
-- Indexes for table `aurum_oracle`
--
ALTER TABLE `aurum_oracle`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reading_date` (`reading_date`);

--
-- Indexes for table `aurum_thoughts`
--
ALTER TABLE `aurum_thoughts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status_priority` (`status`,`priority` DESC,`created_at`),
  ADD KEY `fk_parent_thought` (`parent_thought_id`);

--
-- Indexes for table `chcal_calendars`
--
ALTER TABLE `chcal_calendars`
  ADD PRIMARY KEY (`id`),
  ADD KEY `chcal_calendars_ibfk_1` (`user_id`);

--
-- Indexes for table `chcal_events`
--
ALTER TABLE `chcal_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `calendar_id` (`calendar_id`,`uid`);

--
-- Indexes for table `chcal_event_attendees`
--
ALTER TABLE `chcal_event_attendees`
  ADD PRIMARY KEY (`event_id`,`email`),
  ADD KEY `chcal_event_attendees_ibfk_2` (`user_id`);

--
-- Indexes for table `discord_guilds`
--
ALTER TABLE `discord_guilds`
  ADD PRIMARY KEY (`guild_id`);

--
-- Indexes for table `discord_quote_likes`
--
ALTER TABLE `discord_quote_likes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_like` (`quote_id`,`user_id`);

--
-- Indexes for table `dokuwiki_pages`
--
ALTER TABLE `dokuwiki_pages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `page_id` (`page_id`);
ALTER TABLE `dokuwiki_pages` ADD FULLTEXT KEY `ft_page_search` (`page_id`,`title`,`summary`);

--
-- Indexes for table `dokuwiki_tags`
--
ALTER TABLE `dokuwiki_tags`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_page_tag` (`page_id`,`tag`);

--
-- Indexes for table `email_verification`
--
ALTER TABLE `email_verification`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `verification_code` (`verification_code`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_email_verification_user_used` (`user_id`,`used`);

--
-- Indexes for table `group_agents`
--
ALTER TABLE `group_agents`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_actions`
--
ALTER TABLE `hass_actions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_action_fields`
--
ALTER TABLE `hass_action_fields`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_action_runs`
--
ALTER TABLE `hass_action_runs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `action_id` (`action_id`);

--
-- Indexes for table `hass_items`
--
ALTER TABLE `hass_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_publish_templates`
--
ALTER TABLE `hass_publish_templates`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_publish_template_attributes`
--
ALTER TABLE `hass_publish_template_attributes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `template_id` (`template_id`);

--
-- Indexes for table `hass_publish_tokens`
--
ALTER TABLE `hass_publish_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`);

--
-- Indexes for table `hass_publish_user_items`
--
ALTER TABLE `hass_publish_user_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_template_entity` (`user_id`,`template_id`) USING BTREE,
  ADD KEY `template_id` (`template_id`);

--
-- Indexes for table `hass_remote_connections`
--
ALTER TABLE `hass_remote_connections`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_remote_items`
--
ALTER TABLE `hass_remote_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `connection_id` (`connection_id`);

--
-- Indexes for table `hass_requests`
--
ALTER TABLE `hass_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `entity_id` (`entity_id`);

--
-- Indexes for table `hass_user_item_settings`
--
ALTER TABLE `hass_user_item_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`,`item_id`);

--
-- Indexes for table `hass_user_item_trigger_calendar`
--
ALTER TABLE `hass_user_item_trigger_calendar`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hass_user_item_trigger_time`
--
ALTER TABLE `hass_user_item_trigger_time`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `heppy_quotes`
--
ALTER TABLE `heppy_quotes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `irc_channels`
--
ALTER TABLE `irc_channels`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `irc_channel_modes_roles`
--
ALTER TABLE `irc_channel_modes_roles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `role_id` (`role_id`),
  ADD KEY `irc_channel_modes_roles_ibfk_1` (`channel_id`);

--
-- Indexes for table `irc_login_sessions`
--
ALTER TABLE `irc_login_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `irc_nick` (`irc_nick`);

--
-- Indexes for table `irc_sessions`
--
ALTER TABLE `irc_sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `karma_ledger`
--
ALTER TABLE `karma_ledger`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `karma_rules`
--
ALTER TABLE `karma_rules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `event_type` (`event_type`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `role_id` (`role_id`),
  ADD KEY `idx_roles_guild` (`guild_id`,`role_id`);

--
-- Indexes for table `role_templates`
--
ALTER TABLE `role_templates`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `songs`
--
ALTER TABLE `songs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `task_id` (`task_id`),
  ADD KEY `idx_songs_discord_id` (`discord_id`),
  ADD KEY `idx_songs_status` (`status`);

--
-- Indexes for table `ssh_machines`
--
ALTER TABLE `ssh_machines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `ssh_passwords`
--
ALTER TABLE `ssh_passwords`
  ADD PRIMARY KEY (`id`),
  ADD KEY `machine_id` (`machine_id`),
  ADD KEY `expires_at` (`expires_at`);

--
-- Indexes for table `tarot_cards`
--
ALTER TABLE `tarot_cards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `tarot_decks`
--
ALTER TABLE `tarot_decks`
  ADD PRIMARY KEY (`user_id`,`position`),
  ADD KEY `card_id` (`card_id`);

--
-- Indexes for table `template_skills`
--
ALTER TABLE `template_skills`
  ADD PRIMARY KEY (`id`),
  ADD KEY `template_id` (`template_id`),
  ADD KEY `skill_id` (`skill_id`);

--
-- Indexes for table `temples`
--
ALTER TABLE `temples`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `god_slug` (`god_slug`);

--
-- Indexes for table `temple_actions`
--
ALTER TABLE `temple_actions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_temple_cmd` (`temple_id`,`command_slug`),
  ADD KEY `interface_id` (`interface_id`);

--
-- Indexes for table `temple_hass_interfaces`
--
ALTER TABLE `temple_hass_interfaces`
  ADD PRIMARY KEY (`id`),
  ADD KEY `temple_id` (`temple_id`);

--
-- Indexes for table `temple_scheduled_tasks`
--
ALTER TABLE `temple_scheduled_tasks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_due` (`status`,`run_at`);

--
-- Indexes for table `the_rules`
--
ALTER TABLE `the_rules`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `user_astro`
--
ALTER TABLE `user_astro`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `user_auth_strings`
--
ALTER TABLE `user_auth_strings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `auth_string_idx` (`auth_string`),
  ADD KEY `user_id_idx` (`user_id`);

--
-- Indexes for table `user_karma`
--
ALTER TABLE `user_karma`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `user_nextcloud_auths`
--
ALTER TABLE `user_nextcloud_auths`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD KEY `idx_nc_user_id` (`user_id`);

--
-- Indexes for table `user_personal_profiles`
--
ALTER TABLE `user_personal_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `owner` (`owner`);

--
-- Indexes for table `user_roles`
--
ALTER TABLE `user_roles`
  ADD PRIMARY KEY (`user_id`,`role_id`);

--
-- Indexes for table `user_song_auths`
--
ALTER TABLE `user_song_auths`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_provider` (`user_id`,`provider`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- Indexes for table `user_tokens`
--
ALTER TABLE `user_tokens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `ai_library`
--
ALTER TABLE `ai_library`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `angel_cards`
--
ALTER TABLE `angel_cards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_tokens`
--
ALTER TABLE `api_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `aurum_oracle`
--
ALTER TABLE `aurum_oracle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `aurum_thoughts`
--
ALTER TABLE `aurum_thoughts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `chcal_calendars`
--
ALTER TABLE `chcal_calendars`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `chcal_events`
--
ALTER TABLE `chcal_events`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `discord_quote_likes`
--
ALTER TABLE `discord_quote_likes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dokuwiki_pages`
--
ALTER TABLE `dokuwiki_pages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dokuwiki_tags`
--
ALTER TABLE `dokuwiki_tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_verification`
--
ALTER TABLE `email_verification`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `group_agents`
--
ALTER TABLE `group_agents`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_actions`
--
ALTER TABLE `hass_actions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_action_fields`
--
ALTER TABLE `hass_action_fields`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_action_runs`
--
ALTER TABLE `hass_action_runs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_items`
--
ALTER TABLE `hass_items`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_publish_templates`
--
ALTER TABLE `hass_publish_templates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_publish_template_attributes`
--
ALTER TABLE `hass_publish_template_attributes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_publish_tokens`
--
ALTER TABLE `hass_publish_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_publish_user_items`
--
ALTER TABLE `hass_publish_user_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_remote_connections`
--
ALTER TABLE `hass_remote_connections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_remote_items`
--
ALTER TABLE `hass_remote_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_requests`
--
ALTER TABLE `hass_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_user_item_settings`
--
ALTER TABLE `hass_user_item_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_user_item_trigger_calendar`
--
ALTER TABLE `hass_user_item_trigger_calendar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `hass_user_item_trigger_time`
--
ALTER TABLE `hass_user_item_trigger_time`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `heppy_quotes`
--
ALTER TABLE `heppy_quotes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `irc_channels`
--
ALTER TABLE `irc_channels`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `irc_channel_modes_roles`
--
ALTER TABLE `irc_channel_modes_roles`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `irc_login_sessions`
--
ALTER TABLE `irc_login_sessions`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `irc_sessions`
--
ALTER TABLE `irc_sessions`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `karma_ledger`
--
ALTER TABLE `karma_ledger`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `karma_rules`
--
ALTER TABLE `karma_rules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `role_templates`
--
ALTER TABLE `role_templates`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sessions`
--
ALTER TABLE `sessions`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `songs`
--
ALTER TABLE `songs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ssh_machines`
--
ALTER TABLE `ssh_machines`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ssh_passwords`
--
ALTER TABLE `ssh_passwords`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `template_skills`
--
ALTER TABLE `template_skills`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `temples`
--
ALTER TABLE `temples`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `temple_actions`
--
ALTER TABLE `temple_actions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `temple_hass_interfaces`
--
ALTER TABLE `temple_hass_interfaces`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `temple_scheduled_tasks`
--
ALTER TABLE `temple_scheduled_tasks`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `the_rules`
--
ALTER TABLE `the_rules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_astro`
--
ALTER TABLE `user_astro`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_auth_strings`
--
ALTER TABLE `user_auth_strings`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_nextcloud_auths`
--
ALTER TABLE `user_nextcloud_auths`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_personal_profiles`
--
ALTER TABLE `user_personal_profiles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_song_auths`
--
ALTER TABLE `user_song_auths`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_tokens`
--
ALTER TABLE `user_tokens`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `angel_decks`
--
ALTER TABLE `angel_decks`
  ADD CONSTRAINT `angel_decks_ibfk_1` FOREIGN KEY (`card_id`) REFERENCES `angel_cards` (`id`);

--
-- Constraints for table `aurum_thoughts`
--
ALTER TABLE `aurum_thoughts`
  ADD CONSTRAINT `fk_parent_thought` FOREIGN KEY (`parent_thought_id`) REFERENCES `aurum_thoughts` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `chcal_events`
--
ALTER TABLE `chcal_events`
  ADD CONSTRAINT `chcal_events_ibfk_1` FOREIGN KEY (`calendar_id`) REFERENCES `chcal_calendars` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `chcal_event_attendees`
--
ALTER TABLE `chcal_event_attendees`
  ADD CONSTRAINT `chcal_event_attendees_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `chcal_events` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `dokuwiki_tags`
--
ALTER TABLE `dokuwiki_tags`
  ADD CONSTRAINT `dokuwiki_tags_ibfk_1` FOREIGN KEY (`page_id`) REFERENCES `dokuwiki_pages` (`page_id`) ON DELETE CASCADE;

--
-- Constraints for table `email_verification`
--
ALTER TABLE `email_verification`
  ADD CONSTRAINT `email_verification_fk_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `hass_action_runs`
--
ALTER TABLE `hass_action_runs`
  ADD CONSTRAINT `hass_action_runs_ibfk_1` FOREIGN KEY (`action_id`) REFERENCES `hass_actions` (`id`);

--
-- Constraints for table `hass_publish_template_attributes`
--
ALTER TABLE `hass_publish_template_attributes`
  ADD CONSTRAINT `hass_publish_template_attributes_ibfk_1` FOREIGN KEY (`template_id`) REFERENCES `hass_publish_templates` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `hass_publish_user_items`
--
ALTER TABLE `hass_publish_user_items`
  ADD CONSTRAINT `hass_publish_user_items_ibfk_1` FOREIGN KEY (`template_id`) REFERENCES `hass_publish_templates` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `hass_remote_items`
--
ALTER TABLE `hass_remote_items`
  ADD CONSTRAINT `hass_remote_items_ibfk_1` FOREIGN KEY (`connection_id`) REFERENCES `hass_remote_connections` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `irc_channel_modes_roles`
--
ALTER TABLE `irc_channel_modes_roles`
  ADD CONSTRAINT `irc_channel_modes_roles_ibfk_1` FOREIGN KEY (`channel_id`) REFERENCES `irc_channels` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `irc_channel_modes_roles_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tarot_decks`
--
ALTER TABLE `tarot_decks`
  ADD CONSTRAINT `tarot_decks_ibfk_1` FOREIGN KEY (`card_id`) REFERENCES `tarot_cards` (`id`);

--
-- Constraints for table `template_skills`
--
ALTER TABLE `template_skills`
  ADD CONSTRAINT `template_skills_ibfk_1` FOREIGN KEY (`template_id`) REFERENCES `role_templates` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `template_skills_ibfk_2` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `temple_actions`
--
ALTER TABLE `temple_actions`
  ADD CONSTRAINT `temple_actions_ibfk_1` FOREIGN KEY (`temple_id`) REFERENCES `temples` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `temple_actions_ibfk_2` FOREIGN KEY (`interface_id`) REFERENCES `temple_hass_interfaces` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `temple_hass_interfaces`
--
ALTER TABLE `temple_hass_interfaces`
  ADD CONSTRAINT `temple_hass_interfaces_ibfk_1` FOREIGN KEY (`temple_id`) REFERENCES `temples` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `user_auth_strings`
--
ALTER TABLE `user_auth_strings`
  ADD CONSTRAINT `user_auth_strings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


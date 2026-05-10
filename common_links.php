<?php
// ১. প্রজেক্টের বেস ইউআরএল ডাইনামিকভাবে নির্ধারণ করা
// এটি অটোমেটিক ডিটেক্ট করবে আপনি লোকালহোস্টে আছেন নাকি লাইভ ডোমেইনে
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$domainName = $_SERVER['HTTP_HOST'] . '/';

// আপনার ফোল্ডারের নাম (bmsheba) সহ বেস ইউআরএল তৈরি
$base_url = $protocol . $domainName . "bmsheba/"; 

// ২. গুরুত্বপূর্ণ ফোল্ডারের পাথগুলো ডিফাইন করা
define('ROOT_URL', $base_url);
define('ADMIN_URL', $base_url . 'admin/');
define('ATT_URL', $base_url . 'attendance/');
define('FINANCE_URL', $base_url . 'finance/');
define('ASSETS_URL', $base_url . 'assets/'); 

// ৩. ফাইল পাথের জন্য সহজ ফাংশন
function base_url($path = '') {
    return ROOT_URL . $path;
}
?>
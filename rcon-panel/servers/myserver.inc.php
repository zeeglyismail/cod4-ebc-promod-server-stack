<?php
// here is a place to enter specific settings for this server

$server_ip = 'cod4x';
$server_port = 28960;
$server_rconpass = 'Nadimun1';

$server_timeout = 10;			// bumped from 5 — CoD4x sometimes needs longer
$server_buffer = 4096;			// bumped from 1024 — CoD4x status responses are larger
$server_buffer_results = 8192;	// bumped from 2048
$server_extra_wait = true;		// ENABLED — fixes PHP-Rcon false "invalid password" with CoD4x
$server_extra_footer = true;

// $list_of_gtypes[] = 'utd UT Domination';
// $list_of_maps[] = 'mp_silotown Silotown';     // extra maps for this server

$screenshots_path = '';		// disabled — PunkBuster is off on this server

?>
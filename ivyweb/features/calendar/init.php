<?php
/**
 * Feature: Calendar
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/calendar/class-ical-parser.php';
require_once IVYWEB_PATH . 'features/calendar/class-event-post-type.php';
require_once IVYWEB_PATH . 'features/calendar/class-mrb-integration.php';
require_once IVYWEB_PATH . 'features/calendar/class-calendar-renderer.php';
require_once IVYWEB_PATH . 'features/calendar/admin-user-calendars.php';

// Instantiate the calendar — this registers [ivy_calendar] and all AJAX hooks
new Ivy_Calendar_Renderer();

// Adds the "Event Details" meta box (date/time/location/description) to the
// ivy_cal_event edit screen. Was previously defined but never instantiated,
// which is why editing an event showed only the title field.
new Ivy_Event_Post_Type();

// Office iCal feeds settings page (IvyWeb Settings → Office Calendar) + hourly
// sync. Was defined but never instantiated until 2026-11-04.
new Ivy_ICal_Parser();

// Instantiate the MRB integration if the class exists
if ( class_exists( 'Ivy_MRB_Integration' ) ) {
    new Ivy_MRB_Integration();
}
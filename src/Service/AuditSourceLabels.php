<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Utility\Inflector;

/**
 * What to call a table, in the reader's language.
 *
 * The change history names its rows by the table they came from, and `Inflector::humanize` of
 * a table name is English and only English. A name computed at runtime cannot be translated --
 * `__($humanised)` is invisible to `bin/cake i18n extract` -- so this is a map of literals for
 * the extractor to find. A table with no line here falls back to the humanised English, which
 * the translation audit will point out.
 */
final class AuditSourceLabels
{
    public static function of(string $table): string
    {
        return self::all()[$table] ?? Inflector::humanize($table);
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'club_assets' => __('Club assets'),
            'club_award_recipients' => __('Award recipients'),
            'club_awards' => __('Awards'),
            'club_bylaw_docs' => __('Bylaw documents'),
            'club_coach_roles' => __('Coach roles'),
            'club_coaches' => __('Coaches'),
            'club_coaches_season_practices' => __('Coaches at practices'),
            'club_committee_members' => __('Committee members'),
            'club_committee_objectives' => __('Committee objectives'),
            'club_committees' => __('Committees'),
            'club_event_participants' => __('Event participants'),
            'club_event_types' => __('Event types'),
            'club_events' => __('Events'),
            'club_executive_roles' => __('Executive roles'),
            'club_executive_requests' => __('Changes to the executives'),
            'club_executives' => __('Executives'),
            'club_expense_types' => __('Expense types'),
            'club_expenses' => __('Expenses'),
            'club_fee_schedules' => __('Fee schedules'),
            'club_fee_types' => __('Fee types'),
            'club_governing_bodies' => __('Governing bodies'),
            'club_governing_body_registrations' => __('Governing body registrations'),
            'club_governing_body_years' => __('Governing body years'),
            'club_liability_waivers' => __('Liability waivers'),
            'club_news_articles' => __('News articles'),
            'club_practice_groups' => __('Practice groups'),
            'club_practice_groups_season_practices' => __('Practice groups at practices'),
            'club_privacy_policies' => __('Privacy policies'),
            'club_revenue_types' => __('Revenue types'),
            'club_revenues' => __('Revenues'),
            'club_workout_types' => __('Workout types'),
            'club_workouts' => __('Workouts'),
            'cms_media_item_types' => __('Media item types'),
            'cms_media_items' => __('Media items'),
            'cms_menu_items' => __('Menu items'),
            'cms_menus' => __('Menus'),
            'cms_pages' => __('Pages'),
            'cms_theme_blocks' => __('Theme blocks'),
            'cms_tokens' => __('Site tokens'),
            'cms_widget_templates' => __('Widget templates'),
            'cms_widget_types' => __('Widget types'),
            'cms_widgets' => __('Widgets'),
            'content_photos' => __('Photos'),
            'content_translations' => __('Translations'),
            'email_templates' => __('Email templates'),
            'email_triggers' => __('Email triggers'),
            // Gone since December 2026, with the admin role; the history still has what happened to them.
            'groups' => __('Groups'),
            'locations' => __('Locations'),
            'meet_event_combo_items' => __('Meet event combo items'),
            'meet_event_combos' => __('Meet event combos'),
            'meet_external_ids' => __('Meet external ids'),
            'meet_fees' => __('Meet fees'),
            'meet_participants' => __('Meet participants'),
            'meet_registration_event_combos' => __('Meet registration event combos'),
            'meet_registration_events' => __('Meet registration events'),
            'meet_relay_team_members' => __('Relay team members'),
            'meet_relay_teams' => __('Relay teams'),
            'meet_roles' => __('Meet roles'),
            'meet_rule_groups' => __('Meet rule groups'),
            'meet_rule_items' => __('Meet rule items'),
            'meet_session_events' => __('Meet session events'),
            'meet_session_role_requirements' => __('Meet session role requirements'),
            'meet_sessions' => __('Meet sessions'),
            'meet_swimmer_registrations' => __('Meet swimmer registrations'),
            'meet_swimmers' => __('Meet swimmers'),
            'meet_volunteer_assignments' => __('Volunteer assignments'),
            'meet_volunteers' => __('Meet volunteers'),
            'meets' => __('Meets'),
            'payment_items' => __('Payment items'),
            'payment_refund_reasons' => __('Refund reasons'),
            'payment_types' => __('Payment types'),
            'payments' => __('Payments'),
            'payments_removed_log' => __('Removed payments'),
            'place_types' => __('Place types'),
            'places' => __('Places'),
            'places_swim_courses' => __('Place courses'),
            'season_membership_group_history' => __('Membership group history'),
            'season_membership_package_fees' => __('Package fees'),
            'season_membership_package_practice_groups' => __('Package practice groups'),
            'season_membership_packages' => __('Membership packages'),
            'season_membership_rebates' => __('Membership rebates'),
            'season_memberships' => __('Memberships'),
            'season_practice_guest_dismissals' => __('Guest dismissals'),
            'season_practice_guests' => __('Practice guests'),
            'season_practices' => __('Practices'),
            'season_practices_season_memberships' => __('Attendance'),
            'season_rebate_rules' => __('Rebate rules'),
            'season_rebate_types' => __('Rebate types'),
            'seasons' => __('Seasons'),
            'site_settings' => __('Site settings'),
            'site_styles' => __('Site styles'),
            'social_accounts' => __('Social accounts'),
            'store_group_order_fulfillments' => __('Group order fulfillments'),
            'store_group_order_items' => __('Group order items'),
            'store_group_order_user_items' => __('Group order member items'),
            'store_group_orders' => __('Group orders'),
            'store_inventory_movement_reasons' => __('Inventory movement reasons'),
            'store_inventory_movements' => __('Inventory movements'),
            'store_order_items' => __('Order items'),
            'store_order_statuses' => __('Order statuses'),
            'store_orders' => __('Orders'),
            'store_product_entitlements' => __('Product entitlements'),
            'store_product_photos' => __('Product photos'),
            'store_product_variants' => __('Product variants'),
            'store_products' => __('Products'),
            'store_products_meets' => __('Products at meets'),
            'store_products_seasons' => __('Products in seasons'),
            'store_purchase_order_items' => __('Purchase order items'),
            'store_purchase_orders' => __('Purchase orders'),
            'swim_age_groups' => __('Age groups'),
            'swim_courses' => __('Courses'),
            'swim_event_definitions' => __('Event definitions'),
            'swim_event_types' => __('Swim event types'),
            'swim_events' => __('Swim events'),
            'swim_genders' => __('Genders'),
            'swim_record_sets' => __('Record sets'),
            'swim_records' => __('Records'),
            'swim_relay_sizes' => __('Relay sizes'),
            'swim_service_clubs' => __('Service club codes'),
            'swim_strokes' => __('Strokes'),
            'swim_time_entries' => __('Swim times'),
            'swim_time_entry_splits' => __('Swim time splits'),
            'swim_time_entry_swimmers' => __('Swim time swimmers'),
            'user_duplicate_dismissals' => __('Duplicate account dismissals'),
            'user_swim_services' => __('Swim service links'),
            'users' => __('Users'),
        ];
    }
}

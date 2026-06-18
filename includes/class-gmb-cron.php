<?php
/**
 * WSL_Cron
 *
 * Tâche planifiée WP-Cron : synchronisation quotidienne des magasins.
 * Déclenchement à 3h du matin (heure serveur) chaque jour.
 *
 * Pour garantir l'exécution sur un site peu visité, ajouter dans crontab :
 *   0 3 * * * curl -s https://monsite.fr/wp-cron.php?doing_wp_cron > /dev/null
 */

defined( 'ABSPATH' ) || exit;

class WSL_Cron {

    const HOOK = 'wsl_daily_sync';

    public static function init(): void {
        add_action( self::HOOK, [ 'WSL_GMB_Sync', 'sync_all' ] );
        // Reprise d'une sync interrompue par le budget de temps (événement ponctuel).
        add_action( WSL_GMB_Sync::CONTINUE_HOOK, [ 'WSL_GMB_Sync', 'sync_all' ] );
    }

    public static function schedule(): void {
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( strtotime( 'tomorrow 3am' ), 'daily', self::HOOK );
        }
    }

    public static function unschedule(): void {
        $ts = wp_next_scheduled( self::HOOK );
        if ( $ts ) {
            wp_unschedule_event( $ts, self::HOOK );
        }
        // Nettoie l'éventuelle reprise en attente et le curseur de progression.
        wp_clear_scheduled_hook( WSL_GMB_Sync::CONTINUE_HOOK );
        delete_transient( WSL_GMB_Sync::SYNC_CURSOR );
    }

    public static function next_run(): string {
        $ts = wp_next_scheduled( self::HOOK );
        return $ts ? wp_date( 'd/m/Y à H:i', $ts ) : __( 'Non programmé', 'gbp-store-locator' );
    }
}

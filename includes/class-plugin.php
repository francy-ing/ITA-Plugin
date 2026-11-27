<?php
declare(strict_types=1);

namespace ITA_Entries;

final class Plugin {

	public static function init(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ), 1 );
		add_action( 'init', array( self::class, 'register_assets' ) );
		Data::init();
		Registration::init();
		Entries::init();
		Account::init();
		Orders::init();
		Admin::init();
		Mailer::init();
		Samples::init();
		Rules::init();
	}

	/** Traduzioni dei testi del plugin: file .mo in languages/ oppure WPML String Translation. */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'ita-entries', false, dirname( plugin_basename( ITA_ENTRIES_FILE ) ) . '/languages' );
	}

	public static function register_assets(): void {
		wp_register_style( 'ita-forms', plugins_url( 'assets/ita-forms.css', ITA_ENTRIES_FILE ), array(), ITA_ENTRIES_VERSION );
		wp_register_script( 'ita-registration', plugins_url( 'assets/ita-registration.js', ITA_ENTRIES_FILE ), array(), ITA_ENTRIES_VERSION, true );
		wp_register_script( 'ita-entry', plugins_url( 'assets/ita-entry.js', ITA_ENTRIES_FILE ), array(), ITA_ENTRIES_VERSION, true );
	}

	public static function activate(): void {
		Data::activate();
		delete_option( 'ita_entries_rewrite' ); // rigenera gli indirizzi delle schede dell'area riservata
	}
}

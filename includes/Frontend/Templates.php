<?php
/**
 * Frontend template loading with theme overrides.
 *
 * @package BrainStudioz\DoctorPilot
 */

declare( strict_types=1 );

namespace BrainStudioz\DoctorPilot\Frontend;

use BrainStudioz\DoctorPilot\Application\Search\CandidateRepository;
use BrainStudioz\DoctorPilot\PostTypes\DoctorPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swaps in DoctorPilot templates for the doctor single and archive views.
 *
 * The active theme may override any template by placing a file in a
 * `doctorpilot/` directory (e.g. `doctorpilot/single-doctor.php`); otherwise the
 * plugin default in `templates/` is used.
 */
final class Templates {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'template_include', array( $this, 'template_include' ) );
		add_action( 'pre_get_posts', array( $this, 'exclude_hidden_doctors' ) );
	}

	/**
	 * Leave doctors flagged "Hide from search and listings" out of the main
	 * query on the site search, the doctor archive and doctor taxonomy pages.
	 *
	 * The directory on those pages runs its own query (see
	 * `CandidateRepository`); this keeps WordPress's own search results and
	 * the main query that themes and SEO plugins read in step with it. The
	 * clause matches any post without the flag, so a mixed-type site search
	 * keeps its pages and posts.
	 *
	 * @param \WP_Query $query Query being prepared.
	 * @return void
	 */
	public function exclude_hidden_doctors( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$listing = $query->is_search() || $query->is_post_type_archive( DoctorPostType::POST_TYPE );
		if ( ! $listing ) {
			foreach ( \BrainStudioz\DoctorPilot\Taxonomies\Taxonomies::all() as $taxonomy ) {
				if ( $query->is_tax( $taxonomy ) ) {
					$listing = true;
					break;
				}
			}
		}

		if ( ! $listing ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$meta_query = is_array( $meta_query ) ? $meta_query : array();
		$meta_query[] = CandidateRepository::visible_clause();

		$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Listing pages only.
	}

	/**
	 * Choose the correct template for doctor views.
	 *
	 * @param string $template Resolved template path.
	 * @return string
	 */
	public function template_include( string $template ): string {
		if ( is_singular( DoctorPostType::POST_TYPE ) ) {
			return self::locate( 'single-doctor.php', $template );
		}

		if ( is_post_type_archive( DoctorPostType::POST_TYPE ) || self::is_doctor_taxonomy() ) {
			return self::locate( 'archive-doctor.php', $template );
		}

		return $template;
	}

	/**
	 * Locate a template, preferring a theme override.
	 *
	 * @param string $name     Template file name.
	 * @param string $fallback Fallback template path.
	 * @return string
	 */
	public static function locate( string $name, string $fallback = '' ): string {
		$theme = locate_template( array( 'doctorpilot/' . $name ) );
		if ( '' !== $theme ) {
			return $theme;
		}

		$plugin = DOCTORPILOT_PLUGIN_DIR . 'templates/' . $name;
		if ( is_readable( $plugin ) ) {
			return $plugin;
		}

		return $fallback;
	}

	/**
	 * Whether the current query is a DoctorPilot taxonomy archive.
	 *
	 * Public because the archive template asks the same question when it titles
	 * the page and bridges the queried term into the directory's filters.
	 *
	 * @return bool
	 */
	public static function is_doctor_taxonomy(): bool {
		$taxonomies = \BrainStudioz\DoctorPilot\Taxonomies\Taxonomies::all();

		foreach ( $taxonomies as $taxonomy ) {
			if ( is_tax( $taxonomy ) ) {
				return true;
			}
		}

		return false;
	}
}

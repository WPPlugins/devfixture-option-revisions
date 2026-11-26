<?php
/**
 * Per-site composition root.
 *
 * @package DevFixture\OptionRevisions
 */

namespace DevFixture\OptionRevisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use DevFixture\OptionRevisions\Database\LiveOptions;
use DevFixture\OptionRevisions\Database\RevisionRepository;
use DevFixture\OptionRevisions\Security\ProtectedOptions;
use DevFixture\OptionRevisions\Security\SensitiveDataPolicy;
use DevFixture\OptionRevisions\Security\AccessControl;
use DevFixture\OptionRevisions\Tracking\TrackingRules;
use DevFixture\OptionRevisions\Tracking\OptionTracker;
use DevFixture\OptionRevisions\Tracking\SnapshotService;
use DevFixture\OptionRevisions\Tracking\ContextResolver;
use DevFixture\OptionRevisions\Revisions\RevisionSerializer;
use DevFixture\OptionRevisions\Revisions\RestoreService;
use DevFixture\OptionRevisions\Revisions\DiffService;
use DevFixture\OptionRevisions\Maintenance\RetentionService;
use DevFixture\OptionRevisions\Admin\AdminController;
use DevFixture\OptionRevisions\Database\Schema;
use DevFixture\OptionRevisions\Discovery\Crawler;
use DevFixture\OptionRevisions\Discovery\Observer;

/** Per-site composition root. */
final class Plugin {
	/**
	 * Background option-name discovery.
	 *
	 * @var Crawler
	 */
	public Crawler $crawler;
	/**
	 * Passive runtime discovery.
	 *
	 * @var Observer
	 */
	public Observer $observer;
	/**
	 * Component state.
	 *
	 * @var ?self
	 */
	public static ?self $instance = null;
	/**
	 * Component state.
	 *
	 * @var Settings
	 */
	public Settings $settings;
	/**
	 * Component state.
	 *
	 * @var TrackingRules
	 */
	public TrackingRules $rules;
	/**
	 * Component state.
	 *
	 * @var OptionTracker
	 */
	public OptionTracker $tracker;
	/**
	 * Component state.
	 *
	 * @var RevisionSerializer
	 */
	public RevisionSerializer $serializer;
	/**
	 * Component state.
	 *
	 * @var RevisionRepository
	 */
	public RevisionRepository $repository;
	/**
	 * Component state.
	 *
	 * @var LiveOptions
	 */
	public LiveOptions $live;
	/**
	 * Component state.
	 *
	 * @var RestoreService
	 */
	public RestoreService $restore;
	/**
	 * Component state.
	 *
	 * @var SnapshotService
	 */
	public SnapshotService $snapshots;
	/**
	 * Component state.
	 *
	 * @var RetentionService
	 */
	public RetentionService $retention;
	/**
	 * Component state.
	 *
	 * @var AccessControl
	 */
	public AccessControl $access;
	/**
	 * Component state.
	 *
	 * @var ProtectedOptions
	 */
	public ProtectedOptions $protected_options;
	/**
	 * Component state.
	 *
	 * @var DiffService
	 */
	public DiffService $diff;
	/**
	 * Component state.
	 *
	 * @var ?AdminController
	 */
	private ?AdminController $admin = null;
	/**
	 * Initialize the single request-local composition root.
	 *
	 * @return void Nothing.
	 */
	public static function boot(): void {
		if ( ! self::$instance ) {
			self::$instance = new self();
			add_action( 'switch_blog', array( self::$instance, 'switch_site' ) );
			add_action( 'wp_initialize_site', array( self::$instance, 'new_site' ), 200 );
		}
	}

	/**
	 * Receive the services required by this component.
	 */
	public function __construct() {
		$this->settings          = new Settings();
		$this->protected_options = new ProtectedOptions();
		$this->access            = new AccessControl();
		$this->serializer        = new RevisionSerializer( new SensitiveDataPolicy( $this->settings ) );
		$this->rules             = new TrackingRules( $this->settings, $this->protected_options );
		$this->repository        = new RevisionRepository( $this->serializer, new ContextResolver() );
		$this->live              = new LiveOptions( $this->serializer );
		$this->tracker           = new OptionTracker( $this->rules, $this->serializer, $this->repository, $this->live );
		$this->restore           = new RestoreService( $this->repository, $this->serializer, $this->live, $this->tracker, $this->protected_options, $this->access );
		$this->snapshots         = new SnapshotService( $this->live, $this->repository );
		$this->diff              = new DiffService();
		$this->retention         = new RetentionService( $this->settings );
		$this->crawler           = new Crawler();
		$this->observer          = new Observer();
		$this->observer->enabled = $this->initialize_site();
		$this->tracker->set_enabled( $this->observer->enabled );
		$this->tracker->register();
		$this->crawler->register();
		$this->observer->register();
		add_action( RetentionService::HOOK, array( $this->retention, 'run' ) );
		if ( is_admin() ) {
			$this->admin = new AdminController( $this );
			$this->admin->register();
		}
	}

	/**
	 * Lazily install the current site schema when needed.
	 *
	 * @return bool Whether the site's tables are ready.
	 */
	private function initialize_site(): bool {
		if ( is_multisite() && ! wp_is_site_initialized( get_current_blog_id() ) ) {
			return false; }
		if ( Schema::VERSION !== get_option( 'df_or_schema' ) ) {
			return Activator::site(); }
		Crawler::schedule();
		return true;
	}

	/**
	 * Initialize plugin data only after WordPress finishes creating a site.
	 *
	 * @param \WP_Site $site Newly initialized site.
	 * @return void Nothing.
	 */
	public function new_site( \WP_Site $site ): void {
		switch_to_blog( $site->blog_id );
		$this->tracker->set_enabled( $this->initialize_site() );
		restore_current_blog();
	}

	/**
	 * Invalidate cached settings when the site context changes.
	 *
	 * @return void Nothing.
	 */
	public function switch_site(): void {
		$this->observer->enabled = false;
		$this->settings->clear();
		$this->rules->clear();
		$this->observer->enabled = $this->initialize_site();
		$this->tracker->set_enabled( $this->observer->enabled );
	}
}

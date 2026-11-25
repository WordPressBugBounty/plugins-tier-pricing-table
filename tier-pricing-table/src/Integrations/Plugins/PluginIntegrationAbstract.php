<?php namespace TierPricingTable\Integrations\Plugins;

use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Settings\CustomOptions\TPTIntegrationOption;
use TierPricingTable\Settings\Settings;

abstract class PluginIntegrationAbstract {
	
	use ServiceContainerTrait;
	
	abstract public function getTitle(): string;
	
	abstract public function getDescription(): string;
	
	abstract public function getSlug(): string;
	
	abstract public function run();

	/**
	 * The active plugins' folders, from the raw list they were worked out from.
	 *
	 * @var array{0: array, 1: array<string, true>}|null
	 */
	protected static $activeFolders = null;

	public function __construct() {

		add_filter( 'tiered_pricing_table/settings/integrations_settings', array(
			$this,
			'addToIntegrationsSettings',
		) );

		if ( $this->isEnabled() ) {
			$this->whenPluginAvailable( function () {
				$this->run();
			} );
		}
	}

	/**
	 * Calls back once the integrated plugin is known to be active: at once while the plugins load when its folder is
	 * among the active plugins, else once every plugin has loaded if it is there under another folder name. Never when
	 * the plugin is not there: an integration of a plugin that is not active never runs.
	 */
	protected function whenPluginAvailable( callable $callback ) {
		if ( $this->isPluginFolderActive() ) {
			$callback();

			return;
		}

		$ifLoaded = function () use ( $callback ) {
			if ( $this->isPluginLoaded() ) {
				$callback();
			}
		};

		if ( did_action( 'plugins_loaded' ) ) {
			$ifLoaded();
		} else {
			add_action( 'plugins_loaded', $ifLoaded, $this->getLoadedCheckPriority() );
		}
	}

	/**
	 * When isPluginLoaded() is asked on plugins_loaded: before the plugins start (-1000), unless the plugin is only
	 * known by what it defines once it has started.
	 */
	protected function getLoadedCheckPriority(): int {
		return -1000;
	}

	public function addToIntegrationsSettings( $integrations ) {
		$integrations[] = array(
			'title'                => $this->getTitle(),
			'id'                   => Settings::SETTINGS_PREFIX . '_integration_' . $this->getSlug(),
			'default'              => $this->isActiveByDefault() ? 'yes' : 'no',
			'desc'                 => $this->getDescription(),
			'type'                 => TPTIntegrationOption::FIELD_TYPE,
			'icon_url'             => $this->getIconURL(),
			'author_url'           => $this->getAuthorURL(),
			'integration_category' => $this->getIntegrationCategory(),
			'official'             => $this->isOfficial(),
			'action_links'         => $this->getActionLinks(),
			'meta_pills'           => $this->getMetaPills(),
			'install_slug'         => $this->getPromotedPluginSlug(),
			'plugin_active'        => $this->isPluginAvailable(),
			'plugin_folders'       => $this->getPluginFolders(),
		);

		return $integrations;
	}

	/**
	 * The folders the integrated plugin is installed in ("folder" of "folder/main-file.php" in the list of active
	 * plugins), every edition: free, premium, the WooCommerce.com one. Empty: the integration needs no other plugin.
	 * When an integration works with any of several plugins, all their folders.
	 *
	 * @return string[]
	 */
	public function getPluginFolders(): array {
		return array();
	}

	/**
	 * Whether the integrated plugin is loaded, told by something its main file defines (a constant, a class or a
	 * function): it finds the plugin installed under another folder name. Asked once every plugin has loaded.
	 */
	protected function isPluginLoaded(): bool {
		return ! $this->getPluginFolders();
	}

	/**
	 * Whether the integrated plugin is active (or the integration needs none): only then can the integration be
	 * switched on the Integrations screen, and only then does it run.
	 */
	public function isPluginAvailable(): bool {
		return $this->isPluginFolderActive() || ( did_action( 'plugins_loaded' ) && $this->isPluginLoaded() );
	}

	protected function isPluginFolderActive(): bool {
		$folders = $this->getPluginFolders();

		if ( ! $folders ) {
			return true;
		}

		$active = self::getActiveFolders();

		foreach ( $folders as $folder ) {
			if ( isset( $active[ $folder ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The folders of the active plugins, network-activated ones included.
	 *
	 * @return array<string, true>
	 */
	protected static function getActiveFolders(): array {
		$plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		if ( null === self::$activeFolders || self::$activeFolders[0] !== $plugins ) {
			$folders = array();

			foreach ( $plugins as $plugin ) {
				$folders[ strtok( (string) $plugin, '/' ) ] = true;
			}

			self::$activeFolders = array( $plugins, $folders );
		}

		return self::$activeFolders[1];
	}
	
	/**
	 * Whether the integrated plugin is made by U2Code (the makers of this plugin).
	 * Official integrations get a badge on the integrations screen and are listed first in their category.
	 */
	public function isOfficial(): bool {
		return false;
	}
	
	/**
	 * Optional action links rendered under the integration description
	 * (e.g. install / activate the integrated plugin).
	 *
	 * @return array<int, array{url: string, label: string, target?: string}>
	 */
	public function getActionLinks(): array {
		return array();
	}
	
	/**
	 * Optional short feature highlights rendered as pills under the integration title.
	 *
	 * @return array<int, string>
	 */
	public function getMetaPills(): array {
		return array();
	}
	
	/**
	 * The WordPress.org slug of a U2Code plugin to offer with a one-click install button and its state
	 * (PluginInstaller::plugins()), or '' for none.
	 */
	public function getPromotedPluginSlug(): string {
		return '';
	}

	public function getIconURL(): ?string {
		return $this->getContainer()->getFileManager()->locateAsset( 'admin/integrations/placeholder.png' );
	}
	
	public function getAuthorURL(): ?string {
		return null;
	}
	
	public function isEnabled(): bool {
		
		$isEnabledByDefault = $this->isActiveByDefault() ? 'yes' : 'no';
		
		return $this->getContainer()->getSettings()->get( '_integration_' . $this->getSlug(),
				$isEnabledByDefault ) === 'yes';
	}
	
	protected function isActiveByDefault(): bool {
		return true;
	}
	
	public function getIntegrationCategory(): string {
		return 'other';
	}
}

<?php namespace TierPricingTable\Integrations\Plugins\Elementor;

use Elementor\Plugin;
use TierPricingTable\Integrations\Plugins\PluginIntegrationAbstract;

class ElementorIntegration extends PluginIntegrationAbstract {

	public function getPluginFolders(): array {
		return array( 'elementor' );
	}

	protected function isPluginLoaded(): bool {
		return defined( 'ELEMENTOR_VERSION' );
	}

	public function getTitle(): string {
		return 'Elementor';
	}
	
	public function getDescription(): string {
		return __( 'An Elementor widget with the tiered pricing of a product: its layout, design, tiers, texts, behaviour and style.',
			'tier-pricing-table' );
	}
	
	public function getSlug(): string {
		return 'elementor';
	}
	
	public function getIconURL(): string {
		return $this->getContainer()->getFileManager()->locateAsset( 'admin/integrations/elementor-icon.svg' );
	}
	
	public function getAuthorURL(): string {
		return 'https://wordpress.org/plugins/elementor/';
	}
	
	public function run() {
		// Elementor 3.5 and later: elementor/widgets/register (the hook before it is deprecated)
		if ( defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, '3.5.0', '>=' ) ) {
			add_action( 'elementor/widgets/register', function ( $widgetsManager ) {
				$widgetsManager->register( new ElementorWidget() );
			} );

			return;
		}

		add_action( 'elementor/widgets/widgets_registered', function () {
			Plugin::instance()->widgets_manager->register( new ElementorWidget() );
		} );
	}
}

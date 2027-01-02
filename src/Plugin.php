<?php
/**
 * Plugin bootstrap.
 *
 * @package Pixonaut\WooCommerce
 */

declare(strict_types=1);

namespace Pixonaut\WooCommerce;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use Closure;
use LogicException;
use Pixonaut\WooCommerce\Abilities\Abilities;
use Pixonaut\WooCommerce\Abilities\Ability;
use Pixonaut\WooCommerce\Abilities\ActOnOrderLine;
use Pixonaut\WooCommerce\Abilities\ChangeDeliveryAddress;
use Pixonaut\WooCommerce\Abilities\ConnectionAction;
use Pixonaut\WooCommerce\Abilities\ConnectionStatus;
use Pixonaut\WooCommerce\Admin\PriceExample;
use Pixonaut\WooCommerce\Admin\AttributePriceRuleFields;
use Pixonaut\WooCommerce\Admin\MarginFloorList;
use Pixonaut\WooCommerce\Admin\PricingList;
use Pixonaut\WooCommerce\Admin\PricingPanel;
use Pixonaut\WooCommerce\Admin\VariationPlanPanel;
use Pixonaut\WooCommerce\Api\VariantCosts;
use Pixonaut\WooCommerce\Bridge\Discovery;
use Pixonaut\WooCommerce\Bridge\Status;
use Pixonaut\WooCommerce\Abilities\GetProductForm;
use Pixonaut\WooCommerce\Abilities\GetProductPictureViews;
use Pixonaut\WooCommerce\Abilities\GetProductPrices;
use Pixonaut\WooCommerce\Abilities\GetProductSplitListing;
use Pixonaut\WooCommerce\Abilities\ApprovePageTexts;
use Pixonaut\WooCommerce\Abilities\GetPageTexts;
use Pixonaut\WooCommerce\Abilities\GetProductPages;
use Pixonaut\WooCommerce\Abilities\GetProductThemes;
use Pixonaut\WooCommerce\Abilities\GetThemePages;
use Pixonaut\WooCommerce\Abilities\RebuildProductPages;
use Pixonaut\WooCommerce\Abilities\SetPageSettings;
use Pixonaut\WooCommerce\Abilities\SetPageTexts;
use Pixonaut\WooCommerce\Abilities\LinkProduct;
use Pixonaut\WooCommerce\Abilities\ListProducts;
use Pixonaut\WooCommerce\Abilities\LineView;
use Pixonaut\WooCommerce\Abilities\ListTemplates;
use Pixonaut\WooCommerce\Abilities\MoveProductAttribute;
use Pixonaut\WooCommerce\Abilities\MoveProductTemplate;
use Pixonaut\WooCommerce\Abilities\PersonalisedOrders;
use Pixonaut\WooCommerce\Abilities\PriceProduct;
use Pixonaut\WooCommerce\Abilities\ProductLinks;
use Pixonaut\WooCommerce\Abilities\ProductSetup;
use Pixonaut\WooCommerce\Abilities\ReadPluginSettings;
use Pixonaut\WooCommerce\Abilities\ReadPricingSettings;
use Pixonaut\WooCommerce\Abilities\RecheckProducts;
use Pixonaut\WooCommerce\Abilities\RegenerateProductPictures;
use Pixonaut\WooCommerce\Abilities\ResetStandingLayout;
use Pixonaut\WooCommerce\Abilities\SetAttributeSplitListing;
use Pixonaut\WooCommerce\Abilities\GetAttributeChoicePrices;
use Pixonaut\WooCommerce\Abilities\GetAttributeQueryNames;
use Pixonaut\WooCommerce\Abilities\GetShipping;
use Pixonaut\WooCommerce\Abilities\SetAttributeChoicePrice;
use Pixonaut\WooCommerce\Abilities\SetAttributeQueryName;
use Pixonaut\WooCommerce\Abilities\SetShippingMethod;
use Pixonaut\WooCommerce\Abilities\GetAttributeBlankOptions;
use Pixonaut\WooCommerce\Abilities\SetAttributeBlankOption;
use Pixonaut\WooCommerce\Abilities\GetProductVariationPlan;
use Pixonaut\WooCommerce\Abilities\GenerateProductVariations;
use Pixonaut\WooCommerce\Abilities\VariationGenerator;
use Pixonaut\WooCommerce\Abilities\SetProductSetup;
use Pixonaut\WooCommerce\Abilities\SetVariationsSetup;
use Pixonaut\WooCommerce\Abilities\SetProductForm;
use Pixonaut\WooCommerce\Abilities\SetProductValues;
use Pixonaut\WooCommerce\Abilities\SetProductPictureView;
use Pixonaut\WooCommerce\Abilities\SetProductPriceChanges;
use Pixonaut\WooCommerce\Abilities\SetProductShowcase;
use Pixonaut\WooCommerce\Abilities\SetProductSplitListing;
use Pixonaut\WooCommerce\Abilities\SetProductThemes;
use Pixonaut\WooCommerce\Abilities\SetVariationPrintSize;
use Pixonaut\WooCommerce\Abilities\SetVariationVariants;
use Pixonaut\WooCommerce\Abilities\SetupFields;
use Pixonaut\WooCommerce\Abilities\Store\StoreResources;
use Pixonaut\WooCommerce\Abilities\UnlinkProduct;
use Pixonaut\WooCommerce\Abilities\UpdatePluginSettings;
use Pixonaut\WooCommerce\Abilities\UpdateThemeSettings;
use Pixonaut\WooCommerce\Abilities\GetVariationPictures;
use Pixonaut\WooCommerce\Abilities\GetThemeSettings;
use Pixonaut\WooCommerce\Abilities\SetVariationPictures;
use Pixonaut\WooCommerce\Abilities\VariationPicturesState;
use Pixonaut\WooCommerce\Abilities\UpdatePricingSettings;
use Pixonaut\WooCommerce\Abilities\UseProductPicture;
use Pixonaut\WooCommerce\Admin\BlankFields;
use Pixonaut\WooCommerce\Admin\CatalogueProducts;
use Pixonaut\WooCommerce\Admin\CatalogueSearch;
use Pixonaut\WooCommerce\Admin\ConnectionScreen;
use Pixonaut\WooCommerce\Admin\ConnectNotice;
use Pixonaut\WooCommerce\Admin\PluginLinks;
use Pixonaut\WooCommerce\Admin\DeveloperTools;
use Pixonaut\WooCommerce\Admin\InvalidProductNotice;
use Pixonaut\WooCommerce\Admin\Notices;
use Pixonaut\WooCommerce\Admin\OrderBox;
use Pixonaut\WooCommerce\Admin\LinkedBlank;
use Pixonaut\WooCommerce\Admin\PictureFields;
use Pixonaut\WooCommerce\Admin\RegenerateNow;
use Pixonaut\WooCommerce\Admin\RegeneratePictures;
use Pixonaut\WooCommerce\Admin\VariationPicturesField;
use Pixonaut\WooCommerce\Admin\ShowcaseField;
use Pixonaut\WooCommerce\Admin\SoldRows;
use Pixonaut\WooCommerce\Admin\SplitListingFields;
use Pixonaut\WooCommerce\Admin\SwatchNamesField;
use Pixonaut\WooCommerce\Admin\ChoicePriceField;
use Pixonaut\WooCommerce\Admin\BlankOptionField;
use Pixonaut\WooCommerce\Catalogue\BlankOptionChoices;
use Pixonaut\WooCommerce\Catalogue\GeneratedVariation;
use Pixonaut\WooCommerce\Admin\QueryNameField;
use Pixonaut\WooCommerce\Admin\LayoutAdjustments;
use Pixonaut\WooCommerce\Admin\ProductPanel;
use Pixonaut\WooCommerce\Admin\StatusReport;
use Pixonaut\WooCommerce\Admin\VariantField;
use Pixonaut\WooCommerce\Admin\VariantPairing;
use Pixonaut\WooCommerce\Admin\TrashedProducts;
use Pixonaut\WooCommerce\Admin\VariantNotice;
use Pixonaut\WooCommerce\Admin\VariationPanel;
use Pixonaut\WooCommerce\Admin\VariationPriceRuleField;
use Pixonaut\WooCommerce\Admin\VariationSizeField;
use Pixonaut\WooCommerce\Approval\ChangesRequested;
use Pixonaut\WooCommerce\Approval\DesignApproved;
use Pixonaut\WooCommerce\Approval\DesignRejected;
use Pixonaut\WooCommerce\Approval\LineRefund;
use Pixonaut\WooCommerce\Approval\OrderEdit;
use Pixonaut\WooCommerce\Approval\OrderEditRoute;
use Pixonaut\WooCommerce\Approval\ProofDeadline;
use Pixonaut\WooCommerce\Approval\ProofDenial;
use Pixonaut\WooCommerce\Approval\ProofRequest;
use Pixonaut\WooCommerce\Approval\ProofReturn;
use Pixonaut\WooCommerce\Approval\ProofState;
use Pixonaut\WooCommerce\Approval\ProofTimers;
use Pixonaut\WooCommerce\Api\Catalogue;
use Pixonaut\WooCommerce\Api\Deprecations;
use Pixonaut\WooCommerce\Api\HookListener;
use Pixonaut\WooCommerce\Api\DesignerLinks;
use Pixonaut\WooCommerce\Api\Designs;
use Pixonaut\WooCommerce\Api\Pictures;
use Pixonaut\WooCommerce\Api\Pixonaut;
use Pixonaut\WooCommerce\Api\PixonautValueSets;
use Pixonaut\WooCommerce\Api\PrintshopCatalogue;
use Pixonaut\WooCommerce\Api\RequestLog;
use Pixonaut\WooCommerce\Api\WcLogger;
use Pixonaut\WooCommerce\Catalogue\BlankOptionLinks;
use Pixonaut\WooCommerce\Catalogue\CatalogueCache;
use Pixonaut\WooCommerce\Catalogue\ProductLinker;
use Pixonaut\WooCommerce\Catalogue\MediaSpace;
use Pixonaut\WooCommerce\Catalogue\PictureQueue;
use Pixonaut\WooCommerce\Catalogue\PictureReport;
use Pixonaut\WooCommerce\Catalogue\PictureStorage;
use Pixonaut\WooCommerce\Catalogue\TermPictures;
use Pixonaut\WooCommerce\Catalogue\VariationPictureCost;
use Pixonaut\WooCommerce\Catalogue\PictureRunner;
use Pixonaut\WooCommerce\Catalogue\PictureSlowdown;
use Pixonaut\WooCommerce\Catalogue\PicturesCommand;
use Pixonaut\WooCommerce\Catalogue\ProductPictures;
use Pixonaut\WooCommerce\Catalogue\ProductRecheck;
use Pixonaut\WooCommerce\Catalogue\FilterDataRefresh;
use Pixonaut\WooCommerce\Catalogue\AttributeOrderCache;
use Pixonaut\WooCommerce\Catalogue\FilterIndex;
use Pixonaut\WooCommerce\Catalogue\ArchiveIndexes;
use Pixonaut\WooCommerce\Catalogue\NotLiveProducts;
use Pixonaut\WooCommerce\Catalogue\RequestCache;
use Pixonaut\WooCommerce\Catalogue\Purchasability;
use Pixonaut\WooCommerce\Catalogue\QueueDrain;
use Pixonaut\WooCommerce\Catalogue\SmallerPictures;
use Pixonaut\WooCommerce\Catalogue\LinkCheck;
use Pixonaut\WooCommerce\Catalogue\UnfinishedPictures;
use Pixonaut\WooCommerce\Catalogue\SplitCardImageCopies;
use Pixonaut\WooCommerce\Catalogue\SplitCards;
use Pixonaut\WooCommerce\Catalogue\SplitListing;
use Pixonaut\WooCommerce\Catalogue\StandingRows;
use Pixonaut\WooCommerce\Catalogue\StoppedPictureJobs;
use Pixonaut\WooCommerce\Catalogue\TemplateRename;
use Pixonaut\WooCommerce\Cart\AddToCart;
use Pixonaut\WooCommerce\Cart\CheckoutCheck;
use Pixonaut\WooCommerce\Cart\CartCleanup;
use Pixonaut\WooCommerce\Cart\CartEdit;
use Pixonaut\WooCommerce\Cart\CommitFailures;
use Pixonaut\WooCommerce\Cart\CartEditRoute;
use Pixonaut\WooCommerce\Cart\CartProofs;
use Pixonaut\WooCommerce\Cart\LinePicture;
use Pixonaut\WooCommerce\Cart\DesignBasis;
use Pixonaut\WooCommerce\Cart\CartTemplateRenames;
use Pixonaut\WooCommerce\Cart\ErasedFieldValues;
use Pixonaut\WooCommerce\Cart\InapplicableAttributes;
use Pixonaut\WooCommerce\Cart\CorrectionTrips;
use Pixonaut\WooCommerce\Cart\OrderAgain;
use Pixonaut\WooCommerce\Cart\OrderLines;
use Pixonaut\WooCommerce\Catalogue\ProductVariants;
use Pixonaut\WooCommerce\Catalogue\VariationSizes;
use Pixonaut\WooCommerce\Catalogue\VariantWatch;
use Pixonaut\WooCommerce\Connection\Cipher;
use Pixonaut\WooCommerce\Connection\ConnectAttempts;
use Pixonaut\WooCommerce\Connection\Connection;
use Pixonaut\WooCommerce\Connection\ConnectionStore;
use Pixonaut\WooCommerce\Connection\Credentials;
use Pixonaut\WooCommerce\Connection\StoreAccess;
use Pixonaut\WooCommerce\Connection\StoredConnection;
use Pixonaut\WooCommerce\Connection\WorkspaceSettings;
use Pixonaut\WooCommerce\Conversion\BlankIdsCommand;
use Pixonaut\WooCommerce\Emails\Emails;
use Pixonaut\WooCommerce\Fulfilment\AttentionAlerts;
use Pixonaut\WooCommerce\Fulfilment\CancelTriggers;
use Pixonaut\WooCommerce\Fulfilment\DeliveryChange;
use Pixonaut\WooCommerce\Fulfilment\DesignChanged;
use Pixonaut\WooCommerce\Fulfilment\Fulfiller;
use Pixonaut\WooCommerce\Fulfilment\FulfilmentJobs;
use Pixonaut\WooCommerce\Fulfilment\FulfilmentSweep;
use Pixonaut\WooCommerce\Fulfilment\LineDisplay;
use Pixonaut\WooCommerce\Fulfilment\LinePictures;
use Pixonaut\WooCommerce\Fulfilment\LineActions;
use Pixonaut\WooCommerce\Fulfilment\LineReader;
use Pixonaut\WooCommerce\Fulfilment\LineCancellation;
use Pixonaut\WooCommerce\Fulfilment\OrderCancelled;
use Pixonaut\WooCommerce\Fulfilment\OrderDeliveryChanged;
use Pixonaut\WooCommerce\Fulfilment\OrderEventLines;
use Pixonaut\WooCommerce\Fulfilment\OrderFailed;
use Pixonaut\WooCommerce\Fulfilment\OrderHeld;
use Pixonaut\WooCommerce\Fulfilment\OrderReleased;
use Pixonaut\WooCommerce\Fulfilment\OrderStatusChanged;
use Pixonaut\WooCommerce\Fulfilment\OrderSubmitted;
use Pixonaut\WooCommerce\Fulfilment\ParcelDelivered;
use Pixonaut\WooCommerce\Fulfilment\ParcelShipped;
use Pixonaut\WooCommerce\Fulfilment\ParcelTrackingChanged;
use Pixonaut\WooCommerce\Fulfilment\Shipments;
use Pixonaut\WooCommerce\Migrations\MigrationRunner;
use Pixonaut\WooCommerce\Migrations\Migrations;
use Pixonaut\WooCommerce\Pricing\CostConverter;
use Pixonaut\WooCommerce\Pricing\CostRefresh;
use Pixonaut\WooCommerce\Pricing\ExchangeRates;
use Pixonaut\WooCommerce\Pricing\MarginFloor;
use Pixonaut\WooCommerce\Pricing\ProductPricing;
use Pixonaut\WooCommerce\Pricing\RuleChange;
use Pixonaut\WooCommerce\Privacy\LineErasure;
use Pixonaut\WooCommerce\Privacy\PersonalDataEraser;
use Pixonaut\WooCommerce\Privacy\PersonalDataExporter;
use Pixonaut\WooCommerce\Privacy\PolicyText;
use Pixonaut\WooCommerce\Proofs\ProofCache;
use Pixonaut\WooCommerce\Proofs\ProofRoute;
use Pixonaut\WooCommerce\Proofs\ProofUrls;
use Pixonaut\WooCommerce\Settings\Settings;
use Pixonaut\WooCommerce\Settings\SettingsPage;
use Pixonaut\WooCommerce\ShopTools\ShopToolRoute;
use Pixonaut\WooCommerce\ShopTools\ShopTools;
use Pixonaut\WooCommerce\Storefront\AddAfterApprove;
use Pixonaut\WooCommerce\Storefront\ApplicableAttributeForm;
use Pixonaut\WooCommerce\Storefront\DesignerLinkChanges;
use Pixonaut\WooCommerce\Storefront\DesignerLinkWithdrawals;
use Pixonaut\WooCommerce\Storefront\DesignerVisits;
use Pixonaut\WooCommerce\Storefront\KeptDesignerLinks;
use Pixonaut\WooCommerce\Storefront\CorrectionMount;
use Pixonaut\WooCommerce\Storefront\HostedCorrection;
use Pixonaut\WooCommerce\Storefront\InlineProducts;
use Pixonaut\WooCommerce\Storefront\MovedAttributeLinks;
use Pixonaut\WooCommerce\Storefront\PersonaliseButton;
use Pixonaut\WooCommerce\Storefront\PersonalisedDesigns;
use Pixonaut\WooCommerce\Storefront\ButtonProducts;
use Pixonaut\WooCommerce\Storefront\CardPageHead;
use Pixonaut\WooCommerce\Storefront\CardSitemaps;
use Pixonaut\WooCommerce\Storefront\DeliveryRows;
use Pixonaut\WooCommerce\Storefront\DeliveryTime;
use Pixonaut\WooCommerce\Storefront\DesignerSummary;
use Pixonaut\WooCommerce\Storefront\OpeningDefaults;
use Pixonaut\WooCommerce\Storefront\OpeningPrice;
use Pixonaut\WooCommerce\Storefront\OptionHelp;
use Pixonaut\WooCommerce\Storefront\PrintedOptionPrices;
use Pixonaut\WooCommerce\Storefront\PrintedSwatches;
use Pixonaut\WooCommerce\Storefront\ProductChoicePrices;
use Pixonaut\WooCommerce\Storefront\ServerReads;
use Pixonaut\WooCommerce\Storefront\ServerReadsWarmUp;
use Pixonaut\WooCommerce\Storefront\CardHydration;
use Pixonaut\WooCommerce\Storefront\CardStructuredData;
use Pixonaut\WooCommerce\Storefront\SplitCardFaces;
use Pixonaut\WooCommerce\Storefront\SplitCardListings;
use Pixonaut\WooCommerce\Storefront\ArchiveIndexDiscovery;
use Pixonaut\WooCommerce\Storefront\ArchiveIndexRoute;
use Pixonaut\WooCommerce\Storefront\FilterMatches;
use Pixonaut\WooCommerce\Storefront\DependentFilterQuery;
use Pixonaut\WooCommerce\Storefront\AttributeDependencies;
use Pixonaut\WooCommerce\Storefront\StagePosters;
use Pixonaut\WooCommerce\Storefront\Storefront;
use Pixonaut\WooCommerce\Storefront\SwatchLooks;
use Pixonaut\WooCommerce\Storefront\ChoicePrices;
use Pixonaut\WooCommerce\Storefront\SwatchNames;
use Pixonaut\WooCommerce\Storefront\QueryNames;
use Pixonaut\WooCommerce\Storefront\ShortAddresses;
use Pixonaut\WooCommerce\Storefront\ReadsAhead;
use Pixonaut\WooCommerce\Storefront\UnavailableReports;
use Pixonaut\WooCommerce\Storefront\UnavailableProduct;
use Pixonaut\WooCommerce\Storefront\VariationsUpFront;
use Pixonaut\WooCommerce\Storefront\ProductPageCache;
use Pixonaut\WooCommerce\Theme\ThemeSettings;
use Pixonaut\WooCommerce\Storefront\VariationSlots;
use Pixonaut\WooCommerce\Vendor\Pixonaut\Sdk\Pixonaut as Sdk;
use Pixonaut\WooCommerce\Updates\Updates;
use Pixonaut\WooCommerce\Updates\UpgradeNotice;
use Pixonaut\WooCommerce\Webhooks\Endpoint;
use Pixonaut\WooCommerce\Webhooks\EventsPull;
use Pixonaut\WooCommerce\Themes\Adoption;
use Pixonaut\WooCommerce\Themes\LineNames;
use Pixonaut\WooCommerce\Themes\ReviewThemes;
use Pixonaut\WooCommerce\Themes\PageCheck;
use Pixonaut\WooCommerce\Pages\PageAudit;
use Pixonaut\WooCommerce\Pages\PageContent;
use Pixonaut\WooCommerce\Pages\PageGallery;
use Pixonaut\WooCommerce\Pages\PageTexts;
use Pixonaut\WooCommerce\Pages\PageField;
use Pixonaut\WooCommerce\Pages\PageSwitch;
use Pixonaut\WooCommerce\Pages\PageHeading;
use Pixonaut\WooCommerce\Pages\PagePurge;
use Pixonaut\WooCommerce\Pages\PagePictureFiles;
use Pixonaut\WooCommerce\Pages\PagePictureRoute;
use Pixonaut\WooCommerce\Pages\PagePictures;
use Pixonaut\WooCommerce\Pages\PageAlternates;
use Pixonaut\WooCommerce\Pages\PageRequest;
use Pixonaut\WooCommerce\Pages\PageCards;
use Pixonaut\WooCommerce\Pages\PageSearch;
use Pixonaut\WooCommerce\Pages\PageRows;
use Pixonaut\WooCommerce\Pages\PageSlugs;
use Pixonaut\WooCommerce\Pages\TrashedPages;
use Pixonaut\WooCommerce\Pages\PageUrls;
use Pixonaut\WooCommerce\Pages\PageFeeds;
use Pixonaut\WooCommerce\Admin\ThemeSalesPage;
use Pixonaut\WooCommerce\Themes\Projection;
use Pixonaut\WooCommerce\Themes\UsageReport;
use Pixonaut\WooCommerce\Admin\PageTextBox;
use Pixonaut\WooCommerce\Admin\ProductPagesField;
use Pixonaut\WooCommerce\Admin\ProductThemesField;
use Pixonaut\WooCommerce\Admin\ThemeScreen;
use Pixonaut\WooCommerce\Webhooks\EventStore;
use Pixonaut\WooCommerce\Webhooks\Intake;
use Pixonaut\WooCommerce\Webhooks\Processor;
use Pixonaut\WooCommerce\Webhooks\Receiver;
use WC_Product;

/**
 * Wires the plugin into WordPress. Modules are constructed here by hand.
 */
final class Plugin {

	public const VERSION = '1.53.1'; // phpcs:ignore Squiz.Commenting.InlineComment.InvalidEndChar -- x-release-please-version

	/**
	 * The plugin's slug: its directory and main file on a store, and its text domain.
	 */
	public const SLUG = 'pixonaut-for-woocommerce';

	public const TEXT_DOMAIN = self::SLUG;

	/**
	 * WooCommerce features the plugin declares itself compatible with.
	 */
	public const COMPATIBLE_FEATURES = array( 'custom_order_tables', 'cart_checkout_blocks' );

	/**
	 * Namespace of the plugin's REST routes, under `/wp-json/`.
	 */
	public const REST_NAMESPACE = 'pixonaut/v1';

	private static ?self $instance = null;

	private ?Settings $settings = null;

	private ?Labels $labels = null;

	private ?Templates $templates = null;

	private ?Notices $notices = null;

	private ?ConnectionStore $connection_store = null;

	private ?DeliveryChange $delivery_change = null;

	private ?Pixonaut $pixonaut = null;

	private ?Connection $connection = null;

	private ?StoreAccess $store_access = null;

	private ?WorkspaceSettings $workspace_settings = null;

	private ?Updates $updates = null;

	private ?Catalogue $catalogue = null;

	private ?CatalogueCache $catalogue_cache = null;

	private ?CatalogueSearch $catalogue_search = null;

	private ?CatalogueProducts $catalogue_products = null;

	private ?BlankFields $blank_fields = null;

	private ?PictureQueue $picture_queue = null;

	private ?ProductPictures $product_pictures = null;

	private ?StagePosters $stage_posters = null;

	private ?PictureRunner $picture_runner = null;


	private ?ProductRecheck $product_recheck = null;

	private ?Projection $theme_projection = null;

	private ?UsageReport $usage_report = null;

	private ?ProductThemesField $product_themes_field = null;

	private ?ProductPagesField $product_pages_field = null;

	private ?ProductPricing $product_pricing = null;

	private ?CostRefresh $cost_refresh = null;

	private ?MarginFloor $margin_floor = null;

	private ?TemplateRename $template_rename = null;

	private ?ProductVariants $product_variants = null;

	private ?Processor $webhook_processor = null;

	private ?Endpoint $webhook_endpoint = null;

	private ?Intake $intake = null;

	private ?EventsPull $events_pull = null;

	private ?RequestLog $request_log = null;

	private ?FulfilmentJobs $fulfilment_jobs = null;

	private ?OrderStatusChanged $order_status_changed = null;

	private ?DesignChanged $design_changed = null;

	private ?InlineProducts $inline_products = null;

	private ?CartEdit $cart_edit = null;

	private ?OrderEdit $order_edit = null;

	private ?Storefront $storefront = null;

	private ?OpeningPrice $opening_price = null;

	private ?ProofUrls $proof_urls = null;

	private ?ProofCache $proof_cache = null;

	private ?AddToCart $add_to_cart = null;

	private ?OrderAgain $order_again = null;

	private ?PageCheck $page_check = null;

	private ?CartCleanup $cart_cleanup = null;

	private ?ServerReads $server_reads = null;

	private ?SwatchLooks $swatch_looks = null;

	private ?ProductChoicePrices $choice_prices = null;

	private ?PersonaliseButton $personalise_button = null;

	private ?PersonalisedDesigns $personalised_designs = null;

	private ?KeptDesignerLinks $designer_links = null;

	private ?DesignerLinkWithdrawals $designer_link_withdrawals = null;

	/**
	 * @param string          $file                Absolute path of the main plugin file.
	 * @param MigrationRunner $migrations          Runs pending schema migrations.
	 * @param string|null     $woocommerce_version The WooCommerce version to check; null reads the one that loaded.
	 */
	public function __construct(
		private readonly string $file,
		private readonly MigrationRunner $migrations,
		private readonly ?string $woocommerce_version = null,
	) {
	}

	/**
	 * Creates the plugin once and registers its hooks.
	 *
	 * @param string $file Absolute path of the main plugin file.
	 */
	public static function boot( string $file ): self {
		if ( null === self::$instance ) {
			self::$instance = new self( $file, new MigrationRunner( Migrations::all() ) );
			self::$instance->register();
		}
		return self::$instance;
	}

	/**
	 * The plugin, once booted.
	 *
	 * @throws LogicException Before `boot()`.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			throw new LogicException( 'Pixonaut for WooCommerce has not booted.' );
		}
		return self::$instance;
	}

	public function register(): void {
		( new DeprecatedHooks() )->register();
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ) );
	}

	public function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}
		foreach ( self::COMPATIBLE_FEATURES as $feature ) {
			FeaturesUtil::declare_compatibility( $feature, $this->file, true );
		}
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( $this->file ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- loads the bundled translations, which WordPress does not find on its own.
	}

	/**
	 * Registers the plugin's WP-CLI commands.
	 */
	private function register_commands(): void {
		\WP_CLI::add_command(
			'pixonaut blank-ids',
			new BlankIdsCommand(
				fn (): ?StoredConnection => $this->connection_store()->load(),
				static function ( string $line ): void {
					\WP_CLI::log( $line );
				},
				static function ( string $reason ): void {
					\WP_CLI::error( $reason );
				},
				follow: fn ( bool $write ): array => $this->product_recheck()->follow_templates( $write )
			)
		);
		\WP_CLI::add_command(
			'pixonaut pictures',
			new PicturesCommand(
				function (): ?QueueDrain {
					$runner = $this->picture_runner();
					return null === $runner ? null : new QueueDrain(
						$runner,
						static function ( string $line ): void {
							\WP_CLI::log( $line );
						}
					);
				},
				static function ( string $reason ): void {
					\WP_CLI::error( $reason );
				}
			)
		);
	}

	public function on_plugins_loaded(): void {
		// Updates come first: a store without WooCommerce still gets the release that may fix that.
		$this->updates()->register();
		if ( ! Requirements::woocommerce_active() ) {
			add_action( 'admin_notices', array( Requirements::class, 'woocommerce_notice' ) );
			return;
		}
		if ( ! Requirements::woocommerce_supported( $this->woocommerce_version ?? Requirements::woocommerce_version() ) ) {
			add_action( 'admin_notices', array( Requirements::class, 'woocommerce_version_notice' ) );
			return;
		}
		require_once __DIR__ . '/functions.php';
		$this->migrations->run();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->register_commands();
		}
		$this->request_log()->register();
		$this->notices()->register();
		( new InvalidProductNotice( $this->notices() ) )->register();
		$this->connection()->register();
		$this->store_access()->register();
		( new ShopToolRoute( $this->store_access(), new ShopTools( fn (): ProductLinks => $this->product_links(), fn (): ProductVariants => $this->product_variants(), fn (): ShowcaseField => $this->showcase_field(), fn (): GetProductPictureViews => $this->picture_views(), fn (): SetVariationPrintSize => $this->variation_print_size(), fn (): array => $this->setup_abilities(), fn (): array => $this->pricing_abilities(), fn (): array => $this->settings_abilities(), fn (): array => $this->form_abilities(), fn (): array => $this->variation_abilities(), fn (): RegenerateProductPictures => new RegenerateProductPictures( $this->regenerate_pictures() ), fn (): array => $this->theme_abilities( true ) ), new WcLogger() ) )->register();
		$this->workspace_settings()->register();
		$this->webhook_processor()->register();
		( new Receiver( $this->connection(), $this->intake(), new WcLogger() ) )->register();
		$this->events_pull()->register();
		$this->webhook_endpoint()->register();
		$this->fulfilment_jobs()->register();
		( new FulfilmentSweep( FulfilmentJobs::schedule( ... ), $this->active_connection(), new WcLogger() ) )->register();
		$this->line_cancellation()->register();
		( new CancelTriggers( $this->line_cancellation() ) )->register();
		$this->delivery_change()->register();
		$erasure = $this->line_erasure();
		$erasure->register();
		( new PersonalDataEraser( $erasure ) )->register();
		( new PersonalDataExporter( $this->labels() ) )->register();
		( new PolicyText() )->register();
		( new LineReader( $this->sdk(), $this->order_status_changed(), $this->design_changed(), new WcLogger() ) )->register();
		( new AttentionAlerts( $this->notices() ) )->register();
		( new ProofReturn( $this->order_edit() ) )->register();
		( new ProofTimers( $this->settings(), new WcLogger() ) )->register();
		( new ProofDeadline( $this->sdk(), $this->active_connection(), $this->settings(), $this->proof_denial(), new WcLogger(), static fn (): int => time() ) )->register();
		$this->order_edit()->register();
		( new OrderEditRoute( $this->order_edit(), $this->labels() ) )->register();
		( new Emails( $this->templates(), $this->labels() ) )->register();
		( new LineDisplay( $this->labels(), $this->settings(), $this->templates() ) )->register();
		( new LinePictures( $this->proof_urls(), new LinePicture( $this->settings() ), $this->templates(), $this->labels() ) )->register();
		( new ConnectionScreen( $this->connection(), $this->sdk(), $this->webhook_endpoint(), new Deprecations(), $this->templates(), ConnectionScreen::settings_url(), $this->workspace_settings(), $this->store_access() ) )->register();
		( new SettingsPage( $this->settings(), $this->file, $this->variation_picture_cost() ) )->register();
		( new ConnectNotice( $this->connection(), $this->templates(), ConnectionScreen::settings_url() ) )->register();
		( new DeveloperTools( $this->settings(), $this->connection(), $this->webhook_endpoint(), $this->events_pull(), $this->product_recheck(), $this->catalogue_cache(), $this->designer_links(), $this->request_log(), $this->templates(), $this->file ) )->register();
		( new UpgradeNotice( plugin_basename( $this->file ), self::VERSION, $this->templates() ) )->register();
		( new PluginLinks( plugin_basename( $this->file ), ConnectionScreen::settings_url() ) )->register();
		$designs = new Designs( $this->sdk() );
		$this->add_to_cart()->register();
		$this->order_again()->register();
		( new CheckoutCheck( $this->connection(), $this->sdk(), $this->labels(), new WcLogger() ) )->register();
		( new OrderLines( $this->connection(), $this->sdk(), new WcLogger() ) )->register();
		$this->cart_cleanup()->register();
		( new DesignBasis() )->register();
		$this->proof_cache()->register();
		( new ProofRoute( $this->proof_urls(), $this->proof_cache(), $designs, new WcLogger() ) )->register();
		( new CartProofs( $this->proof_urls(), $this->templates(), $this->labels(), $this->settings(), new LinePicture( $this->settings() ) ) )->register();
		( new ErasedFieldValues() )->register();
		( new CartTemplateRenames() )->register();
		( new InapplicableAttributes() )->register();
		( new ApplicableAttributeForm( $this->file ) )->register();
		$this->cart_edit()->register();
		( new CartEditRoute( $this->cart_edit(), $this->labels() ) )->register();
		( new TermPictures() )->register();
		$this->hosted_correction()->register();
		( new Purchasability() )->register();
		SplitListing::register();
		RequestCache::register();
		SwatchNames::register();
		ChoicePrices::register();
		BlankOptionLinks::register();
		QueryNames::register();
		( new NotLiveProducts() )->register();
		( new UnavailableProduct( $this->labels() ) )->register();
		SplitCards::register();
		SmallerPictures::register();
		UnfinishedPictures::register();
		( new LinkCheck( fn (): Catalogue => $this->catalogue(), $this->notices(), new WcLogger() ) )->register();
		FilterIndex::register();
		AttributeOrderCache::register();
		FilterDataRefresh::register();
		ProductPageCache::register();
		ArchiveIndexes::register();
		SplitCardImageCopies::register();
		$this->product_recheck()->register();
		$this->template_rename()->register();
		( new VariantWatch( $this->product_recheck() ) )->register();
		( new TrashedProducts( $this->notices(), $this->product_recheck() ) )->register();
		$this->product_pictures()->register();
		( new StoppedPictureJobs( $this->product_pictures() ) )->register();
		$this->picture_queue()->register();
		$this->picture_report()->register();
		$this->theme_projection()->register();
		$this->usage_report()->register();
		$this->page_check()->register();
		( new LineNames() )->register();
		( new ReviewThemes( $this->labels() ) )->register();
		( new PageRows() )->register();
		( new PageCards( new WcLogger() ) )->register();
		( new PageSearch() )->register();
		( new PageSlugs() )->register();
		( new TrashedPages( $this->notices(), new WcLogger() ) )->register();
		( new PageUrls() )->register();
		( new PageAlternates() )->register();
		( new PageRequest() )->register();
		( new PagePurge() )->register();
		( new PageField() )->register();
		( new PageSwitch() )->register();
		( new PageHeading() )->register();
		( new PageAudit( new WcLogger() ) )->register();
		( new PagePictures( $this->connection_store(), new PagePictureFiles() ) )->register();
		( new PagePictureRoute( new Pictures( $this->pixonaut() ), $this->connection_store(), new PagePictureFiles(), new WcLogger() ) )->register();
		( new PageTexts() )->register();
		( new PageContent() )->register();
		( new PageGallery() )->register();
		( new PageTextBox( $this->templates() ) )->register();
		PageFeeds::register();
		( new ThemeSalesPage( $this->templates() ) )->register();
		$this->product_pages_field()->register();
		( new ThemeScreen( $this->templates(), $this->file ) )->register();
		$this->product_themes_field()->register();
		// The runners' admin-ajax action is registered once Action Scheduler, which ships the request class, is loaded.
		add_action(
			'action_scheduler_init',
			function (): void {
				$this->picture_runner();
			}
		);
		$this->catalogue_search()->register();
		$this->catalogue_products()->register();
		$this->blank_fields()->register();
		$this->regenerate_pictures()->register();
		$this->variation_pictures_field()->register();
		$this->regenerate_now()->register();
		$this->cost_refresh()->register();
		$this->margin_floor()->register();
		( new RuleChange( $this->product_pricing() ) )->register();
		$this->pricing_panel()->register();
		$this->variation_plan_panel()->register();
		GeneratedVariation::register();
		if ( is_admin() ) {
			( new PricingList( $this->product_pricing() ) )->register();
			( new MarginFloorList( $this->margin_floor(), $this->product_pricing() ) )->register();
			( new AttributePriceRuleFields( $this->product_pricing(), $this->templates() ) )->register();
			( new VariationPriceRuleField( $this->product_pricing(), $this->templates() ) )->register();
			( new PriceExample( $this->product_pricing(), $this->templates() ) )->register();
			$product_panel = $this->product_panel();
			$product_panel->register();
			( new LayoutAdjustments( $this->sdk(), new StandingRows( $this->catalogue(), $designs, $this->sdk(), new WcLogger() ), new WcLogger() ) )->register();
			( new VariationPanel( $product_panel, $this->templates(), $this->variant_field(), $this->showcase_field(), new VariationSizeField( new VariationSizes( $this->catalogue() ), $this->templates(), $product_panel->low_resolution() ) ) )->register();
			( new PictureFields( $this->templates(), $this->settings() ) )->register();
			$this->showcase_field()->register();
			( new SplitListingFields( $this->templates() ) )->register();
			( new SwatchNamesField( $this->templates() ) )->register();
			( new ChoicePriceField( $this->templates() ) )->register();
			( new BlankOptionField( $this->templates(), $this->blank_option_choices() ) )->register();
			( new QueryNameField( $this->templates() ) )->register();
			( new StatusReport( $this->templates() ) )->register();
			( new OrderBox( $this->line_actions(), $this->proof_urls(), $this->templates() ) )->register();
		}
		$this->storefront()->register();
		$this->stage_posters()->register();
		$this->opening_price()->register();
		( new OpeningDefaults() )->register();
		( new VariationsUpFront( $this->inline_products() ) )->register();
		$slots = new VariationSlots( $this->file );
		$slots->register();
		( new DeliveryRows( $this->inline_products(), new DeliveryTime( $this->settings() ), $slots ) )->register();
		( new DesignerSummary( $this->inline_products() ) )->register();
		( new PrintedSwatches( $this->inline_products(), $this->settings(), $this->swatch_looks(), $this->choice_prices() ) )->register();
		( new PrintedOptionPrices( $this->inline_products(), $this->settings(), $this->choice_prices() ) )->register();
		( new OptionHelp( $this->inline_products() ) )->register();
		$this->personalise_button()->register();
		$this->personalised_designs()->register();
		( new MovedAttributeLinks() )->register();
		( new ShortAddresses( $this->file ) )->register();
		$split_card_listings = new SplitCardListings();
		$split_card_listings->register();
		( new SplitCardFaces( $split_card_listings, $this->picture_queue() ) )->register();
		( new CardHydration() )->register();
		( new CardStructuredData() )->register();
		( new FilterMatches() )->register();
		( new DependentFilterQuery() )->register();
		( new ArchiveIndexDiscovery() )->register();
		( new ArchiveIndexRoute() )->register();
		( new AttributeDependencies() )->register();
		( new CardPageHead() )->register();
		( new CardSitemaps() )->register();
		$this->designer_links()->register();
		$this->designer_link_withdrawals()->register();
		( new UnavailableReports( $this->inline_products(), $this->catalogue(), $this->notices(), new WcLogger() ) )->register();
		( new ReadsAhead( $this->inline_products(), $this->server_reads() ) )->register();
		add_action( ServerReadsWarmUp::HOOK, array( $this, 'warm_server_reads' ) );
		$this->abilities()->register();
	}

	/**
	 * The plugin's abilities on the WordPress Abilities API.
	 */
	public function abilities(): Abilities {
		return new Abilities(
			function (): array {
				$panel   = $this->product_panel();
				$setup   = new ProductSetup( $this->settings() );
				$links   = $this->product_links();
				$fields  = $this->setup_fields();
				$designs = new Designs( $this->sdk() );
				$lines   = new LineView( $this->proof_urls() );
				$connect = $this->sdk();
				$views   = $this->picture_views();
				$status  = new ConnectionStatus( $this->connection(), $connect, $this->webhook_endpoint() );
				return array(
					new ListTemplates( $this->catalogue() ),
					new ListProducts( $setup ),
					new LinkProduct( $links ),
					new UnlinkProduct( $links ),
					new SetVariationVariants( $links, $this->product_variants() ),
					...$this->setup_abilities(),
					$this->variation_print_size(),
					new SetProductShowcase( $links, $this->showcase_field(), $views ),
					$views,
					new SetProductPictureView( $views ),
					new GetProductSplitListing(),
					new SetProductSplitListing(),
					new SetAttributeSplitListing(),
					...$this->theme_abilities(),
					new GetAttributeQueryNames(),
					new SetAttributeQueryName(),
					new GetAttributeChoicePrices(),
					new SetAttributeChoicePrice(),
					new GetShipping(),
					new SetShippingMethod(),
					...$this->variation_abilities(),
					new MoveProductTemplate( $links, $fields ),
					new MoveProductAttribute( new WcLogger() ),
					new UseProductPicture( $links, $this->settings() ),
					new ResetStandingLayout( $links, new LayoutAdjustments( $this->sdk(), new StandingRows( $this->catalogue(), $designs, $this->sdk(), new WcLogger() ), new WcLogger() ) ),
					new PersonalisedOrders( $lines, $this->line_actions() ),
					new ActOnOrderLine( $this->line_actions(), $lines ),
					new ChangeDeliveryAddress( $this->delivery_change(), $lines ),
					new RegenerateProductPictures( $this->regenerate_pictures() ),
					new RecheckProducts( $this->connection(), $this->catalogue_cache(), $this->product_recheck() ),
					...$this->settings_abilities(),
					...$this->pricing_abilities(),
					...$this->form_abilities(),
					$status,
					...array_map(
						fn ( string $action ): ConnectionAction => new ConnectionAction( $action, $this->connection(), $connect, $this->webhook_endpoint(), $this->workspace_settings(), $status ),
						ConnectionAction::ACTIONS
					),
					...StoreResources::abilities(),
				);
			}
		);
	}

	/**
	 * The abilities that read and arrange a product's designer form, and
	 * set its own values for its templates' layers.
	 *
	 * @return list<Ability>
	 */
	private function form_abilities(): array {
		$read = new GetProductForm( $this->catalogue_search() );
		return array( $read, new SetProductForm( $read ), new SetProductValues( new PixonautValueSets( $this->pixonaut() ) ) );
	}

	/**
	 * The abilities that read and change the plugin's settings, and the
	 * settings the active theme declares.
	 *
	 * @return list<Ability>
	 */
	private function settings_abilities(): array {
		$variation_pictures = new VariationPicturesState( $this->settings(), $this->variation_pictures_field(), $this->variation_picture_cost() );
		$theme_settings     = new ThemeSettings();
		return array(
			new ReadPluginSettings( $this->settings() ),
			new UpdatePluginSettings( $this->settings(), $this->variation_picture_cost() ),
			new GetVariationPictures( $variation_pictures ),
			new SetVariationPictures( $variation_pictures, $this->settings() ),
			new GetThemeSettings( $theme_settings ),
			new UpdateThemeSettings( $theme_settings ),
		);
	}

	/**
	 * The abilities that read and change the pricing settings and a
	 * product's prices.
	 *
	 * @return list<Ability>
	 */
	private function pricing_abilities(): array {
		$pricing = fn (): ProductPricing => $this->product_pricing();
		return array(
			new ReadPricingSettings( $this->settings() ),
			new UpdatePricingSettings( $this->settings() ),
			new GetProductPrices( $pricing ),
			new PriceProduct( $pricing ),
			new SetProductPriceChanges( $pricing ),
		);
	}

	private function picture_views(): GetProductPictureViews {
		return new GetProductPictureViews( new LinkedBlank( $this->catalogue(), $this->catalogue_cache() ), $this->showcase_field() );
	}

	/**
	 * The abilities that read and set the blank option each global
	 * attribute stands for, read a product's variation plan and generate its
	 * variations.
	 *
	 * @return list<Ability>
	 */
	private function variation_abilities(): array {
		return array(
			new GetAttributeBlankOptions( $this->blank_option_choices() ),
			new SetAttributeBlankOption( $this->blank_option_choices() ),
			new GetProductVariationPlan(),
			new GenerateProductVariations( $this->variation_generator() ),
		);
	}

	/**
	 * Makes a variable product's variations from its plan.
	 *
	 * @param Closure|null $pricing Gives what prices the variations made; null for the plugin's.
	 * @phpstan-param (Closure(): ProductPricing)|null $pricing
	 */
	public function variation_generator( ?Closure $pricing = null ): VariationGenerator {
		return new VariationGenerator( $this->product_links(), $this->setup_fields(), $this->product_variants(), $pricing ?? fn (): ProductPricing => $this->product_pricing() );
	}

	/**
	 * The abilities that set up a product or a variation, and many
	 * variations of one product alike.
	 *
	 * @return list<Ability>
	 */
	private function setup_abilities(): array {
		$one = new SetProductSetup( $this->product_links(), $this->setup_fields() );
		return array( $one, new SetVariationsSetup( $one, $this->catalogue() ) );
	}

	/**
	 * The abilities that read and set the themes a product sells, and its
	 * pages' texts and settings.
	 *
	 * @param bool $for_store Whether they are the store credential's shop tools rather than a user's abilities.
	 * @return list<Ability>
	 */
	private function theme_abilities( bool $for_store = false ): array {
		return array(
			new GetProductThemes(),
			new SetProductThemes( fn (): ProductThemesField => $this->product_themes_field() ),
			new GetProductPages(),
			new GetPageTexts(),
			new SetPageTexts(),
			new ApprovePageTexts( $for_store ),
			new SetPageSettings(),
			new GetThemePages(),
			new RebuildProductPages( fn (): Projection => $this->theme_projection() ),
		);
	}

	private function variation_print_size(): SetVariationPrintSize {
		return new SetVariationPrintSize( $this->product_links(), $this->setup_fields() );
	}

	/**
	 * Turns ability input into the product screen's setup fields, linking a
	 * template given without its version to the live one.
	 */
	private function setup_fields(): SetupFields {
		return new SetupFields( fn (): array => $this->catalogue()->live_versions() );
	}

	private function product_links(): ProductLinks {
		$panel = $this->product_panel();
		return new ProductLinks( $panel, $this->variant_field(), $this->notices(), new ProductSetup( $this->settings() ), new VariationPanel( $panel, $this->templates(), $this->variant_field() ), $this->product_recheck() );
	}

	public function store_access(): StoreAccess {
		$this->store_access ??= new StoreAccess( $this->connection_store(), $this->pixonaut(), new WcLogger() );
		return $this->store_access;
	}

	public function settings(): Settings {
		$this->settings ??= new Settings();
		return $this->settings;
	}

	public function labels(): Labels {
		$this->labels ??= new Labels();
		return $this->labels;
	}

	public function templates(): Templates {
		$this->templates ??= Templates::for_plugin( $this->file );
		return $this->templates;
	}

	public function notices(): Notices {
		$this->notices ??= new Notices( $this->templates() );
		return $this->notices;
	}

	/**
	 * The stored connection, which gives the client its credentials.
	 */
	public function connection_store(): ConnectionStore {
		$this->connection_store ??= new ConnectionStore( Cipher::for_site() );
		return $this->connection_store;
	}

	/**
	 * What `pixonaut_wc_abilities()` answers.
	 */
	public function bridge_discovery(): Discovery {
		return new Discovery();
	}

	/**
	 * What `pixonaut_wc_status()` answers.
	 */
	public function bridge_status(): Status {
		return new Status( $this->connection() );
	}

	/**
	 * Builds the SDK, one client per timeout.
	 */
	public function pixonaut(): Pixonaut {
		$this->pixonaut ??= new Pixonaut( new Credentials( $this->connection_store() ), new WcLogger(), new HookListener( new Deprecations(), null, new WcLogger() ) );
		return $this->pixonaut;
	}

	/**
	 * The SDK, with the usual timeout.
	 */
	public function sdk(): Sdk {
		return $this->pixonaut()->sdk();
	}

	/**
	 * The workspace settings Pixonaut shows the store.
	 */
	public function workspace_settings(): WorkspaceSettings {
		$this->workspace_settings ??= new WorkspaceSettings( $this->connection(), $this->sdk(), new WcLogger() );
		return $this->workspace_settings;
	}

	public function connection(): Connection {
		$this->connection ??= new Connection(
			$this->connection_store(),
			new ConnectAttempts(),
			$this->sdk(),
			$this->notices(),
			new WcLogger(),
			ConnectionScreen::settings_url(),
			null,
			$this->store_access()
		);
		return $this->connection;
	}

	/**
	 * The store's webhook endpoint in Pixonaut.
	 */
	public function webhook_endpoint(): Endpoint {
		$this->webhook_endpoint ??= new Endpoint( $this->connection(), $this->sdk(), new WcLogger() );
		return $this->webhook_endpoint;
	}

	/**
	 * Takes in webhook events, delivered or pulled.
	 */
	public function intake(): Intake {
		$this->intake ??= new Intake( new EventStore(), $this->webhook_processor(), new WcLogger() );
		return $this->intake;
	}

	/**
	 * Pulls the event stream, for events a webhook did not deliver.
	 */
	public function events_pull(): EventsPull {
		$this->events_pull ??= new EventsPull( $this->connection_store(), $this->sdk(), $this->intake(), new WcLogger() );
		return $this->events_pull;
	}

	/**
	 * The developer tools' log of requests to Pixonaut.
	 */
	public function request_log(): RequestLog {
		$this->request_log ??= new RequestLog( $this->settings() );
		return $this->request_log;
	}

	public function updates(): Updates {
		$this->updates ??= Updates::for_plugin( $this->settings(), $this->file );
		return $this->updates;
	}

	public function catalogue(): Catalogue {
		$this->catalogue ??= new Catalogue( $this->sdk() );
		return $this->catalogue;
	}

	public function catalogue_cache(): CatalogueCache {
		$this->catalogue_cache ??= new CatalogueCache( $this->connection_store() );
		return $this->catalogue_cache;
	}

	/**
	 * The admin's catalogue search routes.
	 */
	public function catalogue_search(): CatalogueSearch {
		$this->catalogue_search ??= new CatalogueSearch( $this->catalogue(), $this->catalogue_cache(), $this->sold_rows() );
		return $this->catalogue_search;
	}

	/**
	 * The admin's routes for a printshop's catalogue product picked in place of a blank.
	 */
	public function catalogue_products(): CatalogueProducts {
		$this->catalogue_products ??= new CatalogueProducts( new PrintshopCatalogue( $this->sdk() ) );
		return $this->catalogue_products;
	}

	/**
	 * The product screen's read of a blank picked but not saved yet.
	 */
	public function blank_fields(): BlankFields {
		$this->blank_fields ??= new BlankFields( fn (): ProductPanel => $this->product_panel() );
		return $this->blank_fields;
	}

	/**
	 * Re-checks products when their templates or blanks change.
	 */
	public function product_recheck(): ProductRecheck {
		$this->product_recheck ??= new ProductRecheck(
			new ProductLinker( $this->catalogue(), new Designs( $this->sdk() ), $this->sdk(), new WcLogger() ),
			$this->catalogue(),
			new InvalidProductNotice( $this->notices() ),
			new WcLogger(),
			$this->product_variants(),
			$this->designer_links(),
			function ( WC_Product $product ): void {
				$this->cost_refresh()->rechecked( $product );
				$this->theme_projection()->queue( $product );
			},
			new Adoption( $this->theme_projection(), new WcLogger() )
		);
		return $this->product_recheck;
	}

	/**
	 * Prices products from what the printshop charges for them.
	 */
	public function product_pricing(): ProductPricing {
		$this->product_pricing ??= new ProductPricing( new VariantCosts( $this->sdk() ), $this->settings(), new WcLogger(), static fn (): int => time(), new CostConverter( new ExchangeRates( static fn (): int => time() ), $this->settings() ) );
		return $this->product_pricing;
	}

	/**
	 * Reads the costs of priced products again, daily and after a re-check.
	 */
	public function cost_refresh(): CostRefresh {
		$connection           = $this->active_connection();
		$this->cost_refresh ??= new CostRefresh( $this->product_pricing(), static fn (): bool => null !== $connection(), new WcLogger(), null, fn (): bool => true === $this->settings()->get( Settings::DELIVERY_TIME_SHOW ) );
		return $this->cost_refresh;
	}

	/**
	 * Watches for prices whose margin falls below the store's lowest margin.
	 */
	public function margin_floor(): MarginFloor {
		$this->margin_floor ??= new MarginFloor( $this->product_pricing(), $this->settings() );
		return $this->margin_floor;
	}

	/**
	 * The Prices section of a product's Pixonaut tab, and its route.
	 */
	/**
	 * Variations from the blank, in a variable product's Variations tab.
	 */
	public function variation_plan_panel(): VariationPlanPanel {
		$connection = $this->active_connection();
		return new VariationPlanPanel( fn (): GenerateProductVariations => new GenerateProductVariations( $this->variation_generator() ), $this->templates(), static fn (): bool => null !== $connection() );
	}

	public function pricing_panel(): PricingPanel {
		$connection = $this->active_connection();
		return new PricingPanel( $this->product_pricing(), $this->templates(), static fn (): bool => null !== $connection() );
	}

	/**
	 * Moves the store's references to a template whose id Pixonaut changed.
	 */
	public function template_rename(): TemplateRename {
		$this->template_rename ??= new TemplateRename( new WcLogger() );
		return $this->template_rename;
	}

	/**
	 * Each variation's blank variant.
	 */
	public function product_variants(): ProductVariants {
		$this->product_variants ??= new ProductVariants( $this->catalogue(), new VariantNotice( $this->notices() ) );
		return $this->product_variants;
	}

	/**
	 * The product screen's blank variant field.
	 */
	public function variant_field(): VariantField {
		return new VariantField( $this->product_variants(), $this->product_recheck(), $this->templates(), new WcLogger() );
	}

	public function product_panel(): ProductPanel {
		return new ProductPanel( new ProductLinker( $this->catalogue(), new Designs( $this->sdk() ), $this->sdk(), new WcLogger() ), new LinkedBlank( $this->catalogue(), $this->catalogue_cache() ), $this->notices(), $this->templates(), $this->settings(), $this->file, $this->variant_field(), $this->showcase_field(), $this->regenerate_pictures(), $this->proof_urls(), $this->connection(), new VariantPairing( $this->product_variants(), new LinkedBlank( $this->catalogue(), $this->catalogue_cache() ), $this->variant_field(), $this->templates() ), $this->pricing_panel(), $this->sold_rows(), $this->variation_pictures_field(), $this->product_themes_field() );
	}

	/**
	 * Tells the rows of its blank a product sells.
	 */
	private function sold_rows(): SoldRows {
		return new SoldRows( new LinkedBlank( $this->catalogue(), $this->catalogue_cache() ), $this->product_variants() );
	}

	/**
	 * Draws the products' Pixonaut pictures.
	 */
	public function product_pictures(): ProductPictures {
		$this->product_pictures ??= new ProductPictures( new Pictures( $this->pixonaut() ), $this->catalogue(), $this->catalogue_cache(), new WcLogger(), $this->settings() );
		return $this->product_pictures;
	}

	/**
	 * Regenerate now's routes and dialog.
	 */
	public function regenerate_now(): RegenerateNow {
		return new RegenerateNow( $this->templates(), $this->settings(), $this->regenerate_pictures(), $this->picture_queue(), $this->product_pictures(), $this->file );
	}

	/**
	 * A variable product's Picture for every variation choice, and what a change costs.
	 */
	public function variation_pictures_field(): VariationPicturesField {
		return new VariationPicturesField( $this->templates(), $this->settings(), $this->variation_picture_cost() );
	}

	/**
	 * Works out what each product sells of its templates' themes and layouts.
	 */
	public function theme_projection(): Projection {
		$this->theme_projection ??= new Projection( $this->catalogue(), $this->usage_report(), new WcLogger() );
		return $this->theme_projection;
	}

	/**
	 * Tells Pixonaut which templates, layouts and themes each product sells.
	 */
	public function usage_report(): UsageReport {
		$this->usage_report ??= new UsageReport( $this->connection_store(), $this->sdk(), new WcLogger() );
		return $this->usage_report;
	}

	/**
	 * The Themes section of a product's Pixonaut tab.
	 */
	public function product_themes_field(): ProductThemesField {
		$this->product_themes_field ??= new ProductThemesField( $this->templates(), $this->theme_projection(), $this->product_pages_field() );
		return $this->product_themes_field;
	}

	/**
	 * The Pages section of a product's Pixonaut tab.
	 */
	public function product_pages_field(): ProductPagesField {
		$this->product_pages_field ??= new ProductPagesField( $this->templates() );
		return $this->product_pages_field;
	}

	/**
	 * Tells Pixonaut how much of the shop's storage its pictures take.
	 */
	public function picture_report(): PictureReport {
		return new PictureReport( $this->connection_store(), $this->sdk(), $this->settings(), new PictureStorage(), new MediaSpace(), new WcLogger() );
	}

	/**
	 * What turning a picture for every variation on or off costs the shop's storage.
	 */
	public function variation_picture_cost(): VariationPictureCost {
		return new VariationPictureCost( $this->settings(), new PictureStorage(), new MediaSpace() );
	}

	public function picture_queue(): PictureQueue {
		$this->picture_queue ??= new PictureQueue( $this->settings() );
		return $this->picture_queue;
	}

	/**
	 * The runners that draw pictures at once; null until Action Scheduler is loaded.
	 */
	public function picture_runner(): ?PictureRunner {
		if ( null === $this->picture_runner && did_action( 'action_scheduler_init' ) ) {
			$this->picture_runner = new PictureRunner( null, $this->settings() );
			add_action( 'shutdown', array( $this->picture_runner, 'started' ) );
			add_filter( 'action_scheduler_queue_runner_concurrent_batches', array( $this->picture_runner, 'concurrent_batches' ) );
			$runner = $this->picture_runner;
			add_action(
				PictureSlowdown::RESUME_ACTION,
				static function () use ( $runner ): void {
					PictureSlowdown::resumed( $runner->start( ... ) );
				}
			);
		}
		return $this->picture_runner;
	}

	/**
	 * The product screen's Regenerate in background button, the products list's bulk and row actions, and the button's route.
	 */
	public function regenerate_pictures(): RegeneratePictures {
		return new RegeneratePictures( $this->templates(), $this->settings(), $this->picture_queue(), $this->picture_runner( ... ) );
	}

	/**
	 * The product screen's product images field.
	 */
	public function showcase_field(): ShowcaseField {
		return new ShowcaseField( $this->catalogue(), $this->catalogue_cache(), $this->templates(), $this->settings(), new LinkedBlank( $this->catalogue(), $this->catalogue_cache() ) );
	}

	/**
	 * Handles webhook events, each type by its handler.
	 */
	public function webhook_processor(): Processor {
		$cancelled                 = new OrderCancelled( $this->order_event_lines() );
		$this->webhook_processor ??= new Processor(
			new EventStore(),
			array(
				OrderStatusChanged::TYPE    => array( $this->order_status_changed(), 'handle' ),
				OrderFailed::TYPE           => array( new OrderFailed( $this->order_event_lines() ), 'handle' ),
				OrderHeld::TYPE             => array( new OrderHeld( $this->order_event_lines() ), 'handle' ),
				OrderReleased::TYPE         => array( new OrderReleased( $this->order_event_lines(), $cancelled ), 'handle' ),
				OrderCancelled::TYPE        => array( $cancelled, 'handle' ),
				OrderCancelled::ITEM_TYPE   => array( $cancelled, 'handle' ),
				OrderSubmitted::TYPE        => array( new OrderSubmitted( $this->order_event_lines(), $this->line_actions() ), 'handle' ),
				OrderDeliveryChanged::TYPE  => array( new OrderDeliveryChanged( $this->order_event_lines() ), 'handle' ),
				ParcelShipped::TYPE         => array( new ParcelShipped( $this->order_event_lines(), $this->order_status_changed() ), 'handle' ),
				ParcelTrackingChanged::TYPE => array( new ParcelTrackingChanged( $this->order_event_lines() ), 'handle' ),
				ParcelDelivered::TYPE       => array( new ParcelDelivered( $this->order_event_lines() ), 'handle' ),
				DesignChanged::EDITED       => array( $this->design_changed(), 'handle' ),
				DesignChanged::DELETED      => array( $this->design_changed(), 'handle' ),
				DesignChanged::ERASED       => array( $this->design_changed(), 'handle' ),
				DesignApproved::TYPE        => array( new DesignApproved( $this->connection(), $this->sdk(), new WcLogger() ), 'handle' ),
				ChangesRequested::TYPE      => array( new ChangesRequested( $this->connection(), $this->proof_state() ), 'handle' ),
				DesignRejected::TYPE        => array( new DesignRejected( $this->connection(), $this->sdk(), $this->proof_denial(), new WcLogger() ), 'handle' ),
			) + $this->product_recheck()->handlers()
				+ ( new DesignerLinkChanges( $this->designer_links(), new DesignerLinks( $this->sdk(), new WcLogger() ), new WcLogger() ) )->handlers()
				+ $this->store_access()->handlers()
				+ $this->template_rename()->handlers(),
			new WcLogger(),
			null,
			// A copied site's events wait: they are about the orders of the site it was copied from.
			fn (): bool => Connection::PAUSED_SITE_CHANGED === $this->connection()->paused()
		);
		return $this->webhook_processor;
	}

	private function order_event_lines(): OrderEventLines {
		return new OrderEventLines( $this->connection(), new WcLogger() );
	}

	public function order_status_changed(): OrderStatusChanged {
		$this->order_status_changed ??= new OrderStatusChanged( $this->order_event_lines(), new Shipments() );
		return $this->order_status_changed;
	}

	public function design_changed(): DesignChanged {
		$jobs                   = $this->fulfilment_jobs();
		$this->design_changed ??= new DesignChanged( $this->connection(), $this->sdk(), $jobs->schedule_again( ... ), new WcLogger() );
		return $this->design_changed;
	}

	public function fulfilment_jobs(): FulfilmentJobs {
		$this->fulfilment_jobs ??= new FulfilmentJobs( $this->fulfiller(), $this->active_connection(), new WcLogger() );
		return $this->fulfilment_jobs;
	}

	/**
	 * Cancels lines whose order was cancelled or refunded.
	 */
	public function line_cancellation(): LineCancellation {
		return new LineCancellation( $this->sdk(), $this->active_connection(), new WcLogger() );
	}

	/**
	 * Erases a line's personal data in Pixonaut.
	 */
	public function line_erasure(): LineErasure {
		return new LineErasure( new Designs( $this->sdk() ), $this->sdk(), $this->active_connection(), new WcLogger() );
	}

	/**
	 * What becomes of a proof-by-email line whose proof was denied.
	 */
	public function proof_denial(): ProofDenial {
		return new ProofDenial( $this->settings(), $this->line_cancellation(), new LineRefund() );
	}

	/**
	 * Sends a changed shipping address to each line's printshop order.
	 */
	public function delivery_change(): DeliveryChange {
		$this->delivery_change ??= new DeliveryChange( $this->sdk(), $this->active_connection(), new WcLogger() );
		return $this->delivery_change;
	}

	/**
	 * The actions the order screen offers for a line.
	 */
	public function line_actions(): LineActions {
		return new LineActions(
			$this->sdk(),
			$this->active_connection(),
			$this->order_status_changed(),
			new OrderFailed( $this->order_event_lines() ),
			FulfilmentJobs::schedule( ... ),
			FulfilmentJobs::is_scheduled( ... ),
			new WcLogger()
		);
	}

	public function fulfiller(): Fulfiller {
		return new Fulfiller(
			$this->sdk(),
			$this->active_connection(),
			$this->proof_request()
		);
	}

	/**
	 * `fn(): ?StoredConnection`: the connection to act for; null while there is none or it is paused.
	 */
	private function active_connection(): Closure {
		$store = $this->connection_store();
		return static fn (): ?StoredConnection => null === $store->paused() ? $store->load() : null;
	}

	/**
	 * Asks the customer to approve a proof, for a line whose approval mode is proof by email.
	 */
	public function proof_request(): ProofRequest {
		$settings = $this->settings();
		return new ProofRequest(
			$this->sdk(),
			$this->proof_state(),
			static fn (): int => (int) $settings->get( Settings::PROOF_DEADLINE_DAYS ),
			static fn ( string $locale ): ?string => DesignerLanguage::resolve( $settings, $locale )
		);
	}

	/**
	 * Signs and verifies the `state` proof pages carry back, with a key
	 * derived from the site's salts.
	 */
	public function proof_state(): ProofState {
		return new ProofState( wp_salt( 'auth' ) );
	}

	public function inline_products(): InlineProducts {
		$this->inline_products ??= new InlineProducts( $this->settings(), $this->connection(), $this->cart_edit(), $this->order_edit() );
		return $this->inline_products;
	}

	/**
	 * Edits a cart line's design on its product page.
	 */
	public function cart_edit(): CartEdit {
		$this->cart_edit ??= new CartEdit( $this->connection(), $this->sdk(), $this->settings(), $this->labels(), new WcLogger(), null, $this->add_to_cart(), $this->page_check(), $this->cart_cleanup() );
		return $this->cart_edit;
	}

	/**
	 * Edits an order line's design after the customer asked for changes to its proof.
	 */
	public function order_edit(): OrderEdit {
		$this->order_edit ??= new OrderEdit(
			$this->proof_state(),
			$this->sdk(),
			new CorrectionMount( $this->connection(), $this->sdk(), new WcLogger(), $this->settings() ),
			$this->settings(),
			$this->labels(),
			new WcLogger(),
			FulfilmentJobs::schedule( ... )
		);
		return $this->order_edit;
	}

	/**
	 * Corrects a Personalise-button product's design on Pixonaut's hosted page.
	 */
	public function hosted_correction(): HostedCorrection {
		return new HostedCorrection(
			$this->cart_edit(),
			$this->order_edit(),
			new CorrectionMount( $this->connection(), $this->sdk(), new WcLogger(), $this->settings() ),
			new CorrectionTrips(),
			$this->labels(),
			$this->personalised_designs()
		);
	}

	public function opening_price(): OpeningPrice {
		$this->opening_price ??= new OpeningPrice( $this->inline_products(), new ButtonProducts( $this->settings() ) );
		return $this->opening_price;
	}

	public function server_reads(): ServerReads {
		if ( null === $this->server_reads ) {
			// A page waits for these reads while it renders: they give up sooner than the admin's.
			$storefront_sdk     = $this->pixonaut()->sdk( Pixonaut::STOREFRONT_TIMEOUT_SECONDS );
			$this->server_reads = new ServerReads( new Catalogue( $storefront_sdk ), $this->catalogue_cache(), $storefront_sdk, new ServerReadsWarmUp(), new WcLogger() );
		}
		return $this->server_reads;
	}

	/**
	 * The job reading product pages' Pixonaut reads again before their
	 * kept copies run out, while the store is connected.
	 */
	public function warm_server_reads(): void {
		if ( null === $this->connection_store()->load() ) {
			return;
		}
		( new ServerReadsWarmUp() )->warm( fn ( string $what, array $args ): bool => $this->server_reads()->read_again( $what, $args ) );
	}

	/**
	 * The blank options each global attribute can be linked to.
	 */
	public function blank_option_choices(): BlankOptionChoices {
		return new BlankOptionChoices( fn ( string $blank_id ): array => $this->server_reads()->written_options( $blank_id ) );
	}

	/**
	 * How each value of a product page's attributes looks as a swatch, for
	 * the printed swatches and the storefront script alike.
	 */
	public function swatch_looks(): SwatchLooks {
		$this->swatch_looks ??= new SwatchLooks( $this->server_reads(), $this->settings() );
		return $this->swatch_looks;
	}

	public function choice_prices(): ProductChoicePrices {
		$this->choice_prices ??= new ProductChoicePrices();
		return $this->choice_prices;
	}

	/**
	 * The pictures a product page's preview shows until its designer has drawn.
	 */
	public function stage_posters(): StagePosters {
		$this->stage_posters ??= new StagePosters( new Pictures( $this->pixonaut() ), $this->connection_store(), new WcLogger() );
		return $this->stage_posters;
	}

	public function storefront(): Storefront {
		$this->storefront ??= new Storefront( $this->inline_products(), $this->templates(), $this->labels(), $this->settings(), $this->file, $this->server_reads(), $this->opening_price(), $this->swatch_looks(), $this->stage_posters(), $this->choice_prices() );
		return $this->storefront;
	}

	/**
	 * Mints the signed URLs of proof images, for every screen that shows one.
	 */
	public function proof_urls(): ProofUrls {
		$this->proof_urls ??= new ProofUrls( wp_salt( ProofUrls::SALT_SCHEME ) );
		return $this->proof_urls;
	}

	public function proof_cache(): ProofCache {
		$this->proof_cache ??= new ProofCache();
		return $this->proof_cache;
	}

	/**
	 * The guard on every add of a personalised product to the cart.
	 */
	public function add_to_cart(): AddToCart {
		$this->add_to_cart ??= new AddToCart( $this->connection(), new Designs( $this->sdk() ), $this->sdk(), $this->settings(), $this->labels(), $this->notices(), new WcLogger(), $this->order_again(), null, new CommitFailures( $this->notices(), new WcLogger() ), $this->personalised_designs(), $this->page_check() );
		return $this->add_to_cart;
	}

	/**
	 * Deletes the designs of cart lines that will never be ordered.
	 */
	public function cart_cleanup(): CartCleanup {
		$this->cart_cleanup ??= new CartCleanup( $this->connection(), new Designs( $this->sdk() ), new WcLogger() );
		return $this->cart_cleanup;
	}

	/**
	 * Copies an order line's designs when the customer orders it again.
	 */
	public function order_again(): OrderAgain {
		$this->order_again ??= new OrderAgain( $this->sdk(), $this->cart_cleanup(), new WcLogger(), null, $this->page_check() );
		return $this->order_again;
	}

	/**
	 * Whether a page of a product can be bought, on every path into the cart.
	 */
	public function page_check(): PageCheck {
		$this->page_check ??= new PageCheck();
		return $this->page_check;
	}

	public function personalise_button(): PersonaliseButton {
		$this->personalise_button ??= new PersonaliseButton( new ButtonProducts( $this->settings() ), $this->connection(), $this->designer_links(), new DesignerVisits(), $this->add_to_cart(), $this->storefront(), $this->templates(), $this->labels(), new WcLogger(), $this->opening_price(), $this->personalised_designs(), $this->proof_urls(), new LinePicture( $this->settings() ), new AddAfterApprove( $this->settings() ), $this->server_reads(), $this->sdk() );
		return $this->personalise_button;
	}

	/**
	 * The customer's designs waiting on the Personalise button's product pages.
	 */
	public function personalised_designs(): PersonalisedDesigns {
		$this->personalised_designs ??= new PersonalisedDesigns( $this->cart_cleanup() );
		return $this->personalised_designs;
	}

	/**
	 * Each product's kept designer link.
	 */
	public function designer_links(): KeptDesignerLinks {
		$this->designer_links ??= new KeptDesignerLinks( new DesignerLinks( $this->sdk(), new WcLogger() ), $this->designer_link_withdrawals(), $this->connection(), $this->settings(), $this->notices(), new WcLogger(), fn ( string $blank_id ): array => $this->server_reads()->paged_placements( $blank_id ) );
		return $this->designer_links;
	}

	/**
	 * The designer links waiting to be withdrawn.
	 */
	public function designer_link_withdrawals(): DesignerLinkWithdrawals {
		$this->designer_link_withdrawals ??= new DesignerLinkWithdrawals( new DesignerLinks( $this->sdk(), new WcLogger() ), $this->connection(), new WcLogger() );
		return $this->designer_link_withdrawals;
	}

	public function file(): string {
		return $this->file;
	}
}

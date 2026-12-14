<?php
/**
 * Partner area wrapper with sub-navigation.
 *
 * @var WCPP\Domain\Partner $partner
 * @var string              $tab
 * @var array               $tabs
 * @var array               $data
 */
use WCPP\Frontend\MyAccount;
use WCPP\Support\Template;

defined( 'ABSPATH' ) || exit;
?>
<div class="wcpp wcpp-partner">
	<nav class="wcpp-tabs" aria-label="<?php esc_attr_e( 'Partner sections', 'wc-partner-program' ); ?>">
		<?php foreach ( $tabs as $key => $label ) : ?>
			<a href="<?php echo esc_url( MyAccount::tab_url( $key ) ); ?>" class="<?php echo $key === $tab ? 'is-active' : ''; ?>" <?php echo $key === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="wcpp-panel">
		<?php Template::render( 'myaccount/tab-' . $tab . '.php', array( 'partner' => $partner ) + $data ); ?>
	</div>
</div>

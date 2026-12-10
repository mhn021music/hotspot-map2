<?php
/**
 * Plugin Name: Hotspot Map Builder (نقشه تعاملی نقطه‌ای)
 * Description: ساخت تصویر تعاملی با نقطه، برچسب، خط و کادر؛ با ویرایشگر بصری. تصویر و پنل اطلاعات دو شورتکد جدا هستند و در دو کانتینر المنتور قرار می‌گیرند. دسته‌بندی‌ها، زیردسته‌ها و محصولات ووکامرس خودکار خوانده می‌شوند.
 * Version: 1.5.0
 * Author: MHN
 * Text Domain: hmb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HMB_VER', '1.5.0' );
define( 'HMB_URL', plugin_dir_url( __FILE__ ) );

final class HMB {

	const CPT = 'hmb_map';

	private static $css_done = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_front' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );

		add_shortcode( 'hmb_map', array( __CLASS__, 'sc_map' ) );
		add_shortcode( 'hmb_image', array( __CLASS__, 'sc_image' ) );
		add_shortcode( 'hmb_info', array( __CLASS__, 'sc_info' ) );

		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'cols' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'col_val' ), 10, 2 );

		// پاک شدن کش شمارش با تغییر محصول/موجودی
		foreach ( array( 'save_post_product', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'deleted_post', 'edited_product_cat', 'created_product_cat', 'delete_product_cat' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump_cache' ) );
		}
	}

	/* ---------------------------------------------------------------- CPT */

	public static function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => 'نقشه‌های تعاملی',
					'singular_name' => 'نقشه تعاملی',
					'add_new'       => 'افزودن نقشه',
					'add_new_item'  => 'افزودن نقشه تعاملی',
					'edit_item'     => 'ویرایش نقشه',
					'all_items'     => 'همه نقشه‌ها',
					'menu_name'     => 'نقشه تعاملی',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-location-alt',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
			)
		);
	}

	public static function cols( $c ) {
		$c['hmb_sc'] = 'شورتکدها';
		return $c;
	}

	public static function col_val( $col, $id ) {
		if ( 'hmb_sc' === $col ) {
			echo '<code>[hmb_map id="' . (int) $id . '"]</code><br><code>[hmb_image id="' . (int) $id . '"]</code><br><code>[hmb_info id="' . (int) $id . '"]</code>';
		}
	}

	/* ----------------------------------------------------------- Defaults */

	public static function defaults() {
		return array(
			'main'          => '#1567A8',
			'pill_bg'       => '#FBEADB',
			'pill_text'     => '#0D1B2A',
			'dot'           => '#FFFFFF',
			'panel_bg'      => '#FFFFFF',
			'panel_text'    => '#0D1B2A',
			'panel_muted'   => '#4F6175',
			'row_bg'        => '#EEF4F9',
			'row_text'      => '#0D1B2A',
			'btn_bg'        => '#1567A8',
			'btn_text'      => '#FFFFFF',
			'ok_color'      => '#0E7A4B',
			'zero_color'    => '#C0392B',
			'border_color'  => '#E1ECF6',
			'border_w'      => 0,
			'radius'        => 18,
			'panel_radius'  => 18,
			'panel_pad'     => 22,
			'row_radius'    => 12,
			'title_size'    => 18,
			'text_size'     => 14,
			'thumb'         => 48,
			'max_h'         => 0,
			'cols'          => 1,
			'shadow'        => 'soft',
			'mobile_min'    => 760,
			'scroll_offset' => 80,
			'persian'       => 1,
			'auto_first'    => 0,
			'pulse'         => 1,
			'eager'         => 0,
			'scroll_mobile' => 1,
			'close_btn'     => 1,
			'show_empty'    => 0,
			'only_instock'  => 0,
			'cache'         => 1,
			'layout'        => 'side',
			'in_text'       => '{count} محصول',
			'out_text'      => 'فعلاً محصولی ندارد',
			'empty_text'    => '',
			'custom_css'    => '',
		);
	}

	public static function settings( $id ) {
		$s = get_post_meta( $id, '_hmb_settings', true );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function data( $id ) {
		$raw = get_post_meta( $id, '_hmb_hotspots', true );
		$arr = json_decode( (string) $raw, true );
		return array(
			'image'    => (int) get_post_meta( $id, '_hmb_image', true ),
			'hotspots' => is_array( $arr ) ? $arr : array(),
		);
	}

	/* ------------------------------------------------------------ Metabox */

	public static function add_box() {
		add_meta_box( 'hmb_editor', 'ویرایشگر نقشه تعاملی', array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' );
	}

	public static function admin_assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || self::CPT !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'hmb-admin', HMB_URL . 'assets/admin.css', array(), HMB_VER );
		wp_enqueue_script( 'hmb-admin', HMB_URL . 'assets/admin.js', array(), HMB_VER, true );

		// لیست سلسله‌مراتبی دسته‌بندی‌ها: [slug, name, depth]
		$cats = array();
		if ( taxonomy_exists( 'product_cat' ) ) {
			$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
			if ( ! is_wp_error( $terms ) ) {
				$by = array();
				foreach ( $terms as $t ) {
					$by[ (int) $t->parent ][] = $t;
				}
				$walk = function ( $pid, $depth ) use ( &$walk, &$by, &$cats ) {
					if ( empty( $by[ $pid ] ) ) {
						return;
					}
					foreach ( $by[ $pid ] as $t ) {
						$cats[] = array( $t->slug, $t->name, $depth );
						$walk( (int) $t->term_id, $depth + 1 );
					}
				};
				$walk( 0, 0 );
			}
		}
		wp_localize_script( 'hmb-admin', 'HMB_ED', array( 'cats' => $cats ) );
	}

	/* --- ردیف‌های تنظیمات (هر کدام با توضیح) --- */

	private static function help( $desc ) {
		return $desc ? '<p class="description hmb-desc">' . wp_kses( $desc, array( 'strong' => array(), 'code' => array(), 'br' => array() ) ) . '</p>' : '';
	}

	private static function color_row( $key, $label, $s, $desc = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="color" name="hmb_s[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '">' . self::help( $desc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function num_row( $key, $label, $s, $min, $max, $desc = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="number" min="' . (int) $min . '" max="' . (int) $max . '" name="hmb_s[' . esc_attr( $key ) . ']" value="' . (int) $s[ $key ] . '">' . self::help( $desc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function chk_row( $key, $label, $s, $desc = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="hmb_s[' . esc_attr( $key ) . ']" value="1" ' . checked( ! empty( $s[ $key ] ), true, false ) . '> فعال باشد</label>' . self::help( $desc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function text_row( $key, $label, $s, $desc = '', $ph = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="text" class="large-text" name="hmb_s[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '" placeholder="' . esc_attr( $ph ) . '">' . self::help( $desc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function sel_row( $key, $label, $s, $options, $desc = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><select name="hmb_s[' . esc_attr( $key ) . ']">';
		foreach ( $options as $v => $t ) {
			echo '<option value="' . esc_attr( $v ) . '" ' . selected( $s[ $key ], $v, false ) . '>' . esc_html( $t ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</select>' . self::help( $desc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function box( $post ) {
		$d   = self::data( $post->ID );
		$s   = self::settings( $post->ID );
		$url = $d['image'] ? wp_get_attachment_image_url( $d['image'], 'large' ) : '';
		$id  = (int) $post->ID;
		wp_nonce_field( 'hmb_save', 'hmb_nonce' );
		?>
		<div id="hmb-box">

			<details class="hmb-guide" open>
				<summary>راهنمای سریع: این افزونه چطور کار می‌کند؟</summary>
				<div class="hmb-guide-body">
					<p><strong>ایده کلی:</strong> یک عکس دارید. روی بخش‌های مختلف عکس «نقطه» می‌گذارید. کاربر روی نقطه کلیک می‌کند و در یک کادر جدا («پنل اطلاعات») اطلاعات همان بخش را می‌بیند، مثلاً دسته‌بندی‌های محصول و تعداد محصولاتشان. تا کاربر کلیک نکرده، پنل دیده نمی‌شود.</p>
					<ol>
						<li><strong>تصویر:</strong> با دکمه «انتخاب / تغییر تصویر» عکس را از کتابخانه رسانه برمی‌دارید.</li>
						<li><strong>نقطه:</strong> دایره کوچک چشمک‌زن روی عکس. با «+ افزودن نقطه» و کلیک روی عکس ساخته می‌شود و با کشیدن جابه‌جا می‌شود. هر تعداد که بخواهید می‌توانید بسازید.</li>
						<li><strong>برچسب:</strong> کادر کرم‌رنگ با یک نوشته (مثل «یونیت زیر سینک») کنار نقطه. جدا از نقطه کشیده می‌شود تا روی بخش‌های مهم عکس نیفتد.</li>
						<li><strong>خط اتصال:</strong> یک خط باریک بین نقطه و برچسب. برای هر نقطه جدا روشن یا خاموش می‌شود.</li>
						<li><strong>کادر قابل‌کلیک (اختیاری):</strong> یک مستطیل نامرئی روی کل آن بخش از عکس (مثلاً یک کابینت). کاربر می‌تواند روی کل بخش کلیک کند و بعد از انتخاب دورش کادر رنگی می‌افتد.</li>
						<li><strong>پنل اطلاعات:</strong> کادری که بعد از کلیک روی یک نقطه باز می‌شود. محتوایش را از «دسته‌بندی‌های نمایشی» همان نقطه می‌گیرد و خودکار از ووکامرس خوانده می‌شود (تعداد، زیردسته‌ها، محصولات).</li>
						<li><strong>آیتم‌های اضافه (اختیاری):</strong> ردیف‌های ساده دلخواه در پنل، مثل یک لینک «مشاوره تلفنی».</li>
					</ol>
					<p><strong>در المنتور:</strong> شورتکد تصویر را در یک کانتینر و شورتکد پنل را در کانتینر دیگر بگذارید (هر جای صفحه که خواستید). در موبایل با کلیک روی نقطه، صفحه خودش به پنل می‌رود.</p>
					<p>
						<code>[hmb_image id="<?php echo $id; ?>"]</code> فقط تصویر با نقطه‌ها<br>
						<code>[hmb_info id="<?php echo $id; ?>"]</code> فقط پنل اطلاعات<br>
						<code>[hmb_map id="<?php echo $id; ?>"]</code> هر دو کنار هم در یک چیدمان آماده
					</p>
					<p class="hmb-muted">شورتکدها بعد از «ذخیره» کار می‌کنند. تغییرات این صفحه تا ذخیره نکنید روی سایت اعمال نمی‌شود.</p>
				</div>
			</details>

			<p>
				<button type="button" class="button button-secondary" id="hmb-pick">انتخاب / تغییر تصویر</button>
				<input type="hidden" name="hmb_image" id="hmb-image" value="<?php echo (int) $d['image']; ?>">
				<span class="description">تصویری با کیفیت و عرض حداقل ۱۲۰۰ پیکسل پیشنهاد می‌شود.</span>
			</p>

			<div id="hmb-ed">
				<div class="hmb-left">
					<div class="hmb-toolbar">
						<button type="button" class="button button-primary" id="hmb-add">+ افزودن نقطه</button>
						<span id="hmb-hint">«+ افزودن نقطه» را بزنید، بعد روی جای دلخواه عکس کلیک کنید. هر چیزی را (نقطه، برچسب، کادر) با کشیدن جابه‌جا کنید. کادر را از دایره آبی گوشه پایین‌راستش تغییر اندازه دهید.</span>
					</div>
					<div id="hmb-canvas"><img id="hmb-img" alt="" src="<?php echo esc_url( $url ); ?>"><div id="hmb-layer"></div></div>
					<p id="hmb-noimg">ابتدا یک تصویر انتخاب کنید.</p>
				</div>
				<div class="hmb-right">
					<div id="hmb-list"></div>
					<div id="hmb-form"></div>
				</div>
			</div>

			<input type="hidden" name="hmb_hotspots" id="hmb-data" value="<?php echo esc_attr( wp_json_encode( $d['hotspots'] ) ); ?>">
			<datalist id="hmb-cats"></datalist>

			<h3>ظاهر تصویر و نقطه‌ها</h3>
			<p class="description">این بخش فقط ظاهر خود عکس، نقطه‌ها و برچسب‌ها را تعیین می‌کند. ظاهر پنل اطلاعات در بخش بعدی است.</p>
			<table class="form-table hmb-settings"><tbody>
				<?php
				self::color_row( 'main', 'رنگ اصلی (حالت انتخاب‌شده)', $s, 'وقتی کاربر روی یک نقطه کلیک می‌کند، همان نقطه و برچسب و خطش به این رنگ درمی‌آیند تا معلوم باشد کدام انتخاب شده.' );
				self::color_row( 'pill_bg', 'پس‌زمینه برچسب‌ها', $s, 'رنگ زمینه کادر برچسب‌های روی عکس در حالت عادی (قبل از کلیک).' );
				self::color_row( 'pill_text', 'رنگ نوشته برچسب‌ها', $s, 'رنگ متن داخل برچسب‌ها. حواستان باشد با پس‌زمینه برچسب کنتراست خوبی داشته باشد.' );
				self::color_row( 'dot', 'رنگ نقطه', $s, 'رنگ نقطه کوچک وسط دایره چشمک‌زن.' );
				self::num_row( 'radius', 'گردی گوشه‌های قاب تصویر (px)', $s, 0, 60, 'عدد بزرگ‌تر = گوشه‌های گردتر. ۰ = گوشه‌های تیز.' );
				self::num_row( 'mobile_min', 'عرض تصویر در موبایل (px)', $s, 320, 2000, 'در گوشی اگر عکس را کاملاً کوچک کنیم برچسب‌ها ریز و ناخوانا می‌شوند. برای همین در موبایل عکس با این عرض ثابت نمایش داده می‌شود و کاربر آن را به چپ و راست می‌کشد تا بقیه‌اش را ببیند. عدد بزرگ‌تر = برچسب‌ها بزرگ‌تر و خواناتر، ولی کشیدن بیشتر لازم است.' );
				self::chk_row( 'pulse', 'انیمیشن چشمک‌زن نقطه‌ها', $s, '<strong>اگر فعال باشد:</strong> دور هر نقطه یک حلقه آرام بزرگ و محو می‌شود تا توجه کاربر جلب شود که می‌شود کلیک کرد.<br><strong>اگر غیرفعال باشد:</strong> نقطه‌ها ثابت و بدون حرکت‌اند.' );
				self::chk_row( 'eager', 'تصویر بالای صفحه (هیرو) است', $s, '<strong>اگر فعال باشد:</strong> تصویر بلافاصله و با اولویت بالا بارگذاری می‌شود و افزونه‌های بهینه‌سازی (لیزی‌لود) آن را به تأخیر نمی‌اندازند. فقط وقتی تیک بزنید که تصویر اولین چیزی است که کاربر می‌بیند.<br><strong>اگر غیرفعال باشد:</strong> تصویر به‌صورت تنبل (lazy) لود می‌شود تا صفحه سریع‌تر باز شود. برای تصویری که پایین‌تر در صفحه است همین را بگذارید.' );
				?>
			</tbody></table>

			<h3>ظاهر و رفتار پنل اطلاعات</h3>
			<p class="description">پنل اطلاعات همان کادری است که بعد از کلیک روی نقطه، دسته‌بندی‌ها و محصولات را نشان می‌دهد.</p>
			<table class="form-table hmb-settings"><tbody>
				<?php
				self::color_row( 'panel_bg', 'پس‌زمینه پنل', $s, 'رنگ زمینه کل کادر پنل.' );
				self::color_row( 'panel_text', 'رنگ عنوان و نوشته‌های اصلی', $s, 'رنگ عنوان بزرگ بالای پنل.' );
				self::color_row( 'panel_muted', 'رنگ توضیحات', $s, 'رنگ متن توضیح زیر عنوان و عنوان‌های کوچک مثل «زیردسته‌ها» و «محصولات».' );
				self::color_row( 'row_bg', 'پس‌زمینه ردیف‌ها', $s, 'رنگ زمینه هر ردیف داخل پنل (هر زیردسته، هر محصول، هر آیتم اضافه).' );
				self::color_row( 'row_text', 'رنگ نوشته ردیف‌ها', $s, 'رنگ نام زیردسته‌ها و محصولات.' );
				self::color_row( 'btn_bg', 'پس‌زمینه دکمه «مشاهده همه»', $s, 'بالای هر دسته یک دکمه بزرگ «مشاهده همه …» هست که به صفحه آن دسته در فروشگاه می‌رود. این رنگ زمینه آن دکمه است.' );
				self::color_row( 'btn_text', 'رنگ نوشته دکمه «مشاهده همه»', $s, 'رنگ نوشته روی همان دکمه.' );
				self::color_row( 'ok_color', 'رنگ تعداد محصول و قیمت', $s, 'رنگ عبارتی مثل «۱۲ محصول» وقتی دسته محصول دارد، و رنگ قیمت محصولات.' );
				self::color_row( 'zero_color', 'رنگ «دسته خالی»', $s, 'رنگ عبارت «فعلاً محصولی ندارد» وقتی دسته‌ای هیچ محصولی ندارد.' );
				self::color_row( 'border_color', 'رنگ حاشیه', $s, 'رنگ خط دور پنل و خط جداکننده بین دسته‌ها. حاشیه پنل فقط وقتی دیده می‌شود که ضخامتش را بیش از ۰ بگذارید.' );
				self::num_row( 'border_w', 'ضخامت حاشیه پنل (px)', $s, 0, 8, '۰ = بدون حاشیه دور پنل. عدد مثلاً ۱ یا ۲ = یک خط دور پنل با رنگ بالا.' );
				self::num_row( 'panel_radius', 'گردی گوشه‌های پنل (px)', $s, 0, 60, 'عدد بزرگ‌تر = گردتر. ۰ = گوشه تیز.' );
				self::num_row( 'panel_pad', 'فاصله داخلی پنل (px)', $s, 0, 60, 'فاصله بین لبه پنل و محتوای داخلش. عدد بزرگ‌تر = پنل بازتر و باهوا.' );
				self::num_row( 'row_radius', 'گردی گوشه ردیف‌ها (px)', $s, 0, 40, 'گردی گوشه هر ردیف و دکمه «مشاهده همه».' );
				self::num_row( 'title_size', 'اندازه عنوان پنل (px)', $s, 12, 40, 'اندازه فونت عنوان بالای پنل.' );
				self::num_row( 'text_size', 'اندازه متن پنل (px)', $s, 11, 24, 'اندازه فونت ردیف‌ها و توضیحات. اندازه نوشته‌های ریزتر (مثل تعداد محصول) خودکار از روی همین حساب می‌شود.' );
				self::num_row( 'thumb', 'اندازه تصویر محصول (px)', $s, 24, 120, 'تصویر کوچک کنار هر محصول. فقط وقتی «نمایش خود محصولات» روشن است دیده می‌شود.' );
				self::num_row( 'max_h', 'حداکثر ارتفاع پنل (px)', $s, 0, 1200, '۰ = پنل هر قدر محتوا داشته باشد بلند می‌شود. اگر مثلاً ۴۰۰ بگذارید و محتوا بلندتر شود، پنل همان‌جا قطع می‌شود و داخلش اسکرول می‌خورد (مناسب وقتی تعداد محصولات زیاد است).' );
				self::num_row( 'cols', 'تعداد ستون زیردسته‌ها', $s, 1, 3, '۱ = زیردسته‌ها زیر هم. ۲ = دوتا دوتا کنار هم. ۳ = سه‌تا سه‌تا. برای پنل‌های کم‌عرض ۱ مناسب‌تر است.' );
				self::sel_row( 'shadow', 'سایه پنل', $s, array( 'none' => 'بدون سایه', 'soft' => 'ملایم', 'strong' => 'پررنگ' ), 'سایه‌ای که پنل را کمی از زمینه صفحه بالا می‌آورد.' );
				self::text_row( 'in_text', 'عبارت تعداد محصولات', $s, 'چیزی که کنار هر دسته نوشته می‌شود. عبارت <code>{count}</code> با عدد واقعی جایگزین می‌شود. مثلاً با «{count} محصول» می‌شود «۱۲ محصول»، و با «{count} مدل موجود» می‌شود «۱۲ مدل موجود».' );
				self::text_row( 'out_text', 'عبارت دسته خالی', $s, 'وقتی دسته‌ای هیچ محصولی ندارد (یا با تیک «فقط موجودها» هیچ محصول موجودی ندارد) به‌جای عدد این نوشته می‌آید.' );
				self::chk_row( 'close_btn', 'دکمه بستن (×)', $s, '<strong>اگر فعال باشد:</strong> گوشه پنل یک دکمه × می‌آید که پنل را می‌بندد و دوباره مخفی می‌کند.<br><strong>اگر غیرفعال باشد:</strong> پنل بسته نمی‌شود؛ فقط با کلیک روی نقطه دیگر محتوایش عوض می‌شود.' );
				self::chk_row( 'auto_first', 'اولین نقطه از ابتدا باز باشد', $s, '<strong>اگر فعال باشد:</strong> به‌محض باز شدن صفحه، اولین نقطه انتخاب شده و پنلش باز است (کاربر بدون کلیک هم اطلاعاتی می‌بیند).<br><strong>اگر غیرفعال باشد (پیشنهادی):</strong> همه‌چیز بسته است و پنل کاملاً نامرئی می‌ماند تا کاربر روی نقطه‌ای کلیک کند.' );
				self::chk_row( 'show_empty', 'نمایش پنل قبل از کلیک', $s, '<strong>اگر فعال باشد:</strong> قبل از اینکه کاربر کلیک کند، پنل با متن راهنمای زیر دیده می‌شود (مثلاً «روی یکی از نقطه‌ها بزنید»).<br><strong>اگر غیرفعال باشد (پیشنهادی):</strong> قبل از کلیک هیچ اثری از پنل نیست، نه کادری و نه فضای خالی.' );
				self::text_row( 'empty_text', 'متن پنل قبل از کلیک', $s, 'فقط وقتی «نمایش پنل قبل از کلیک» فعال است استفاده می‌شود.', 'مثلاً: روی یکی از نقطه‌ها بزنید' );
				self::chk_row( 'persian', 'اعداد فارسی', $s, '<strong>اگر فعال باشد:</strong> تعدادها با رقم فارسی نوشته می‌شوند (۱۲).<br><strong>اگر غیرفعال باشد:</strong> با رقم انگلیسی (12).' );
				self::chk_row( 'only_instock', 'فقط محصولات موجود', $s, '<strong>اگر فعال باشد:</strong> فقط محصولاتی که الان موجود (instock) هستند شمرده و لیست می‌شوند. محصول ناموجود نه در تعداد می‌آید و نه در لیست.<br><strong>اگر غیرفعال باشد:</strong> همه محصولات منتشرشده شمرده و لیست می‌شوند، حتی اگر ناموجود باشند.' );
				self::chk_row( 'scroll_mobile', 'اسکرول خودکار به پنل در موبایل', $s, '<strong>اگر فعال باشد:</strong> در گوشی، وقتی کاربر روی نقطه‌ای کلیک می‌کند، صفحه خودش پایین (یا بالا) می‌رود تا پنل اطلاعات جلوی چشم باشد، هر جای صفحه که پنل قرار داده باشید.<br><strong>اگر غیرفعال باشد:</strong> کاربر باید خودش اسکرول کند. روی کامپیوتر این رفتار هیچ‌وقت اتفاق نمی‌افتد.' );
				self::num_row( 'scroll_offset', 'فاصله از بالا هنگام اسکرول (px)', $s, 0, 400, 'اگر سایت شما هدر ثابتی دارد که بالای صفحه می‌ماند، ارتفاع آن را بگذارید (مثلاً ۸۰) تا پنل بعد از اسکرول زیر هدر پنهان نشود. فقط وقتی «اسکرول خودکار» فعال است اثر دارد.' );
				self::sel_row( 'layout', 'چیدمان شورتکد [hmb_map]', $s, array( 'side' => 'پنل کنار تصویر', 'below' => 'پنل زیر تصویر' ), 'فقط برای شورتکد <code>[hmb_map]</code> که تصویر و پنل را با هم می‌آورد. اگر تصویر و پنل را در دو کانتینر جدا المنتور می‌گذارید (با دو شورتکد <code>[hmb_image]</code> و <code>[hmb_info]</code>) این گزینه اصلاً اثری ندارد.' );
				self::chk_row( 'cache', 'کش خروجی (سرعت بیشتر)', $s, '<strong>اگر فعال باشد (پیشنهادی):</strong> پنل اطلاعات و تصویر یک بار ساخته و ذخیره می‌شوند و در بازدیدهای بعدی بدون هیچ پرس‌وجوی دیتابیس نمایش داده می‌شوند. کش خودکار پاک می‌شود وقتی محصول، موجودی، دسته‌بندی یا همین نقشه را ذخیره کنید. قیمت‌های داخل لیست محصولات حداکثر تا ۶ ساعت بعد (اگر قیمت را مستقیم و بدون ذخیره عادی عوض کردید) به‌روز می‌شوند، یا با یک بار «به‌روزرسانی» همین نقشه.<br><strong>اگر غیرفعال باشد:</strong> در هر بازدید همه‌چیز دوباره از دیتابیس خوانده می‌شود (کندتر؛ فقط برای عیب‌یابی مناسب است).' );
				?>
				<tr><th>CSS دلخواه</th><td>
					<?php if ( current_user_can( 'unfiltered_html' ) ) : ?>
						<textarea name="hmb_s[custom_css]" rows="8" class="large-text code" dir="ltr" placeholder=".hmb-info .hmb-card h3 { letter-spacing: 0; }"><?php echo esc_textarea( $s['custom_css'] ); ?></textarea>
						<p class="description hmb-desc">برای کسانی که از گزینه‌های بالا فراتر می‌خواهند: کد CSS خودتان را اینجا بنویسید تا فقط روی همین نقشه اعمال شود. اگر CSS بلد نیستید خالی بگذارید.</p>
						<p class="description" dir="ltr" style="text-align:left">Selectors: .hmb-info · .hmb-card · .hmb-card h3 · .hmb-card p · a.hmb-all · .hmb-block · .hmb-sub · .hmb-cats a · .hmb-prods a · .hmb-th · .hmb-t · .hmb-b · .hmb-pr · .hmb-close | .hmb-wrap · .hmb-dot · .hmb-pill · .hmb-area</p>
					<?php else : ?>
						<span class="description">فقط مدیران سایت می‌توانند CSS دلخواه را تغییر دهند.</span>
					<?php endif; ?>
				</td></tr>
			</tbody></table>
		</div>
		<?php
	}

	/* --------------------------------------------------------------- Save */

	private static function pct( $v ) {
		return round( max( 0, min( 100, (float) $v ) ), 2 );
	}

	private static function clean_hotspots( $arr ) {
		$out = array();
		foreach ( array_slice( $arr, 0, 80 ) as $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$a     = isset( $h['area'] ) && is_array( $h['area'] ) ? $h['area'] : array();
			$items = array();
			foreach ( array_slice( isset( $h['items'] ) && is_array( $h['items'] ) ? $h['items'] : array(), 0, 40 ) as $it ) {
				if ( ! is_array( $it ) ) {
					continue;
				}
				$items[] = array(
					'mode'  => ( isset( $it['mode'] ) && 'manual' === $it['mode'] ) ? 'manual' : 'cat',
					'slug'  => isset( $it['slug'] ) ? sanitize_title( $it['slug'] ) : '',
					'title' => isset( $it['title'] ) ? sanitize_text_field( $it['title'] ) : '',
					'url'   => isset( $it['url'] ) ? esc_url_raw( $it['url'] ) : '',
					'text'  => isset( $it['text'] ) ? sanitize_text_field( $it['text'] ) : '',
				);
			}

			$cats_clean = array();
			if ( isset( $h['cats'] ) && is_array( $h['cats'] ) ) {
				foreach ( array_slice( $h['cats'], 0, 40 ) as $c ) {
					$c = sanitize_title( $c );
					if ( '' !== $c && ! in_array( $c, $cats_clean, true ) ) {
						$cats_clean[] = $c;
					}
				}
			}
			if ( ! $cats_clean && ! empty( $h['cat'] ) ) {
				$cats_clean[] = sanitize_title( $h['cat'] );
			}

			$out[] = array(
				'x'             => self::pct( isset( $h['x'] ) ? $h['x'] : 50 ),
				'y'             => self::pct( isset( $h['y'] ) ? $h['y'] : 50 ),
				'label'         => isset( $h['label'] ) ? sanitize_text_field( $h['label'] ) : '',
				'sub'           => isset( $h['sub'] ) ? sanitize_text_field( $h['sub'] ) : '',
				'lx'            => self::pct( isset( $h['lx'] ) ? $h['lx'] : 50 ),
				'ly'            => self::pct( isset( $h['ly'] ) ? $h['ly'] : 50 ),
				'line'          => ! empty( $h['line'] ) ? 1 : 0,
				'area'          => array(
					'on' => ! empty( $a['on'] ) ? 1 : 0,
					'x'  => self::pct( isset( $a['x'] ) ? $a['x'] : 0 ),
					'y'  => self::pct( isset( $a['y'] ) ? $a['y'] : 0 ),
					'w'  => max( 1, self::pct( isset( $a['w'] ) ? $a['w'] : 10 ) ),
					'h'  => max( 1, self::pct( isset( $a['h'] ) ? $a['h'] : 10 ) ),
				),
				'cats'          => $cats_clean,
				'show_sub'      => isset( $h['show_sub'] ) ? ( ! empty( $h['show_sub'] ) ? 1 : 0 ) : 1,
				'show_products' => ! empty( $h['show_products'] ) ? 1 : 0,
				'max'           => isset( $h['max'] ) ? max( 0, min( 100, (int) $h['max'] ) ) : 8,
				'title'         => isset( $h['title'] ) ? sanitize_text_field( $h['title'] ) : '',
				'desc'          => isset( $h['desc'] ) ? sanitize_textarea_field( $h['desc'] ) : '',
				'items'         => $items,
			);
		}
		return $out;
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['hmb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hmb_nonce'] ) ), 'hmb_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_hmb_image', isset( $_POST['hmb_image'] ) ? absint( $_POST['hmb_image'] ) : 0 );

		$raw = isset( $_POST['hmb_hotspots'] ) ? wp_unslash( $_POST['hmb_hotspots'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$arr = json_decode( $raw, true );
		update_post_meta( $post_id, '_hmb_hotspots', wp_slash( wp_json_encode( self::clean_hotspots( is_array( $arr ) ? $arr : array() ) ) ) );

		$in  = isset( $_POST['hmb_s'] ) && is_array( $_POST['hmb_s'] ) ? wp_unslash( $_POST['hmb_s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$def = self::defaults();
		$old = self::settings( $post_id );
		$s   = array();

		foreach ( array( 'main', 'pill_bg', 'pill_text', 'dot', 'panel_bg', 'panel_text', 'panel_muted', 'row_bg', 'row_text', 'btn_bg', 'btn_text', 'ok_color', 'zero_color', 'border_color' ) as $k ) {
			$c       = isset( $in[ $k ] ) ? sanitize_hex_color( $in[ $k ] ) : '';
			$s[ $k ] = $c ? $c : $def[ $k ];
		}
		$ranges = array(
			'radius'        => array( 0, 60 ),
			'panel_radius'  => array( 0, 60 ),
			'panel_pad'     => array( 0, 60 ),
			'row_radius'    => array( 0, 40 ),
			'title_size'    => array( 12, 40 ),
			'text_size'     => array( 11, 24 ),
			'border_w'      => array( 0, 8 ),
			'mobile_min'    => array( 320, 2000 ),
			'scroll_offset' => array( 0, 400 ),
			'thumb'         => array( 24, 120 ),
			'max_h'         => array( 0, 1200 ),
			'cols'          => array( 1, 3 ),
		);
		foreach ( $ranges as $k => $r ) {
			$s[ $k ] = isset( $in[ $k ] ) ? max( $r[0], min( $r[1], (int) $in[ $k ] ) ) : $def[ $k ];
		}
		$s['layout'] = ( isset( $in['layout'] ) && 'below' === $in['layout'] ) ? 'below' : 'side';
		$s['shadow'] = ( isset( $in['shadow'] ) && in_array( $in['shadow'], array( 'none', 'soft', 'strong' ), true ) ) ? $in['shadow'] : 'soft';
		foreach ( array( 'persian', 'auto_first', 'pulse', 'eager', 'scroll_mobile', 'only_instock', 'close_btn', 'show_empty', 'cache' ) as $k ) {
			$s[ $k ] = ! empty( $in[ $k ] ) ? 1 : 0;
		}
		foreach ( array( 'in_text', 'out_text', 'empty_text' ) as $k ) {
			$s[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : $def[ $k ];
		}
		// CSS دلخواه: فقط کاربران با دسترسی unfiltered_html
		if ( current_user_can( 'unfiltered_html' ) && isset( $in['custom_css'] ) ) {
			$css             = wp_strip_all_tags( (string) $in['custom_css'] );
			$css             = preg_replace( '/@import|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding/i', '', $css );
			$s['custom_css'] = trim( (string) $css );
		} else {
			$s['custom_css'] = $old['custom_css'];
		}
		update_post_meta( $post_id, '_hmb_settings', $s );
		self::bump_cache();
	}

	/* ------------------------------------------------------ Stock counting */

	public static function bump_cache() {
		update_option( 'hmb_cache_ver', time(), false );
	}

	private static function tax_query( $slug ) {
		return array(
			'relation' => 'AND',
			array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => array( $slug ), 'include_children' => true ),
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		);
	}

	private static function cache_ver() {
		static $v = null;
		if ( null === $v ) {
			$v = (string) get_option( 'hmb_cache_ver', '0' );
		}
		return $v;
	}

	/** تعداد همه محصولات دسته + زیردسته‌های آن (کش‌شده؛ یک ردیف ثابت برای هر دسته، بدون انباشت) */
	private static function count_products( $slug, $only_instock ) {
		$ver = self::cache_ver();
		$key = 'hmb_c_' . md5( $slug . '|' . (int) $only_instock );
		$c   = get_transient( $key );
		if ( is_array( $c ) && isset( $c['v'], $c['d'] ) && $c['v'] === $ver ) {
			return (int) $c['d'];
		}
		$args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => self::tax_query( $slug ), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( $only_instock ) {
			$args['meta_query'] = array( array( 'key' => '_stock_status', 'value' => 'instock' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$q = new WP_Query( $args );
		$n = (int) $q->found_posts;
		set_transient( $key, array( 'v' => $ver, 'd' => $n ), 12 * HOUR_IN_SECONDS );
		return $n;
	}

	/** شناسه محصولات دسته + زیردسته‌ها */
	private static function product_ids( $slug, $only_instock, $max ) {
		$max = $max > 0 ? min( 100, $max ) : 100;
		$ver = self::cache_ver();
		$key = 'hmb_p_' . md5( $slug . '|' . (int) $only_instock . '|' . $max );
		$c   = get_transient( $key );
		if ( is_array( $c ) && isset( $c['v'], $c['d'] ) && $c['v'] === $ver && is_array( $c['d'] ) ) {
			return $c['d'];
		}
		$args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => $max,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'orderby'                => 'menu_order title',
			'order'                  => 'ASC',
			'tax_query'              => self::tax_query( $slug ), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( $only_instock ) {
			$args['meta_query'] = array( array( 'key' => '_stock_status', 'value' => 'instock' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$q   = new WP_Query( $args );
		$ids = array_map( 'intval', $q->posts );
		set_transient( $key, array( 'v' => $ver, 'd' => $ids ), 12 * HOUR_IN_SECONDS );
		return $ids;
	}

	/** کش خروجی HTML (یک ردیف ثابت برای هر نقشه و بخش؛ با تغییر امضا بازنویسی می‌شود) */
	private static function cached( $id, $part, $salt, $cb, $s ) {
		if ( empty( $s['cache'] ) || apply_filters( 'hmb_disable_cache', false, $id ) ) {
			return $cb();
		}
		$p = get_post( $id );
		if ( ! $p || 'publish' !== $p->post_status ) {
			return $cb();
		}
		$sig = md5( implode( '|', array( self::cache_ver(), $p->post_modified_gmt, HMB_VER, get_locale(), (string) $salt, (string) apply_filters( 'hmb_cache_salt', '', $id ) ) ) );
		$key = 'hmb_h_' . $part . '_' . (int) $id;
		$c   = get_transient( $key );
		if ( is_array( $c ) && isset( $c['k'], $c['h'] ) && $c['k'] === $sig ) {
			return $c['h'];
		}
		$h = $cb();
		set_transient( $key, array( 'k' => $sig, 'h' => $h ), 6 * HOUR_IN_SECONDS );
		return $h;
	}

	private static function num( $n, $persian ) {
		$n = (string) $n;
		return $persian ? strtr( $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) ) : $n;
	}

	/* ----------------------------------------------------------- Front end */

	public static function register_front() {
		$min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
		if ( $min && ! file_exists( plugin_dir_path( __FILE__ ) . 'assets/front.min.css' ) ) {
			$min = '';
		}
		wp_register_style( 'hmb-front', HMB_URL . 'assets/front' . $min . '.css', array(), HMB_VER );
		wp_register_script( 'hmb-front', HMB_URL . 'assets/front' . $min . '.js', array(), HMB_VER, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	/**
	 * اگر شورتکد در محتوای همین صفحه (یا داده المنتور آن) باشد، CSS را زودتر در head بارگذاری می‌کنیم
	 * تا صفحه بدون پرش و لرزش رندر شود. در بقیه صفحه‌ها اصلاً چیزی لود نمی‌شود.
	 */
	public static function maybe_enqueue() {
		$p = null;
		if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) ) {
			$p = get_post( wc_get_page_id( 'shop' ) );
		} elseif ( is_singular() ) {
			$p = get_queried_object();
		}
		if ( ! $p || empty( $p->ID ) ) {
			return;
		}
		$hit = false !== strpos( (string) $p->post_content, '[hmb_' );
		if ( ! $hit ) {
			$e = get_post_meta( $p->ID, '_elementor_data', true );
			$hit = is_string( $e ) && false !== strpos( $e, '[hmb_' );
		}
		if ( $hit ) {
			self::enqueue();
		}
	}

	private static function usable( $id ) {
		$p = $id ? get_post( $id ) : null;
		if ( ! $p || self::CPT !== $p->post_type ) {
			return false;
		}
		return 'publish' === $p->post_status || current_user_can( 'edit_post', $id );
	}

	private static function vars( $s ) {
		$colors = array(
			'main'         => '--hmb-main',
			'pill_bg'      => '--hmb-pill-bg',
			'pill_text'    => '--hmb-pill-text',
			'dot'          => '--hmb-dot',
			'panel_bg'     => '--hmb-panel',
			'panel_text'   => '--hmb-ptext',
			'panel_muted'  => '--hmb-pmuted',
			'row_bg'       => '--hmb-row-bg',
			'row_text'     => '--hmb-row-text',
			'btn_bg'       => '--hmb-btn-bg',
			'btn_text'     => '--hmb-btn-text',
			'ok_color'     => '--hmb-ok',
			'zero_color'   => '--hmb-zero',
			'border_color' => '--hmb-pborder',
		);
		$px     = array(
			'radius'        => '--hmb-radius',
			'panel_radius'  => '--hmb-pradius',
			'panel_pad'     => '--hmb-ppad',
			'row_radius'    => '--hmb-rrad',
			'title_size'    => '--hmb-tsize',
			'text_size'     => '--hmb-fsize',
			'border_w'      => '--hmb-pbw',
			'mobile_min'    => '--hmb-min',
			'scroll_offset' => '--hmb-offset',
			'thumb'         => '--hmb-thumb',
		);
		$out    = '';
		foreach ( $colors as $k => $v ) {
			$out .= $v . ':' . $s[ $k ] . ';';
		}
		foreach ( $px as $k => $v ) {
			$out .= $v . ':' . (int) $s[ $k ] . 'px;';
		}
		$out   .= '--hmb-pmaxh:' . ( (int) $s['max_h'] > 0 ? (int) $s['max_h'] . 'px' : 'none' ) . ';';
		$out   .= '--hmb-cols:' . max( 1, (int) $s['cols'] ) . ';';
		$shadow = array(
			'none'   => 'none',
			'soft'   => '0 14px 40px rgba(21,103,168,.12)',
			'strong' => '0 24px 60px rgba(13,27,42,.28)',
		);
		$out   .= '--hmb-pshadow:' . $shadow[ $s['shadow'] ] . ';';
		return $out;
	}

	private static function css_once( $id, $s ) {
		if ( '' === trim( (string) $s['custom_css'] ) || isset( self::$css_done[ $id ] ) ) {
			return '';
		}
		self::$css_done[ $id ] = true;
		return '<style id="hmb-css-' . (int) $id . '">' . wp_strip_all_tags( $s['custom_css'] ) . '</style>';
	}

	private static function enqueue() {
		wp_enqueue_style( 'hmb-front' );
		wp_enqueue_script( 'hmb-front' );
	}

	public static function sc_image( $atts ) {
		$a  = shortcode_atts( array( 'id' => 0 ), $atts, 'hmb_image' );
		$id = (int) $a['id'];
		return self::usable( $id ) ? self::render_image( $id ) : '';
	}

	public static function sc_info( $atts ) {
		$a  = shortcode_atts( array( 'id' => 0 ), $atts, 'hmb_info' );
		$id = (int) $a['id'];
		return self::usable( $id ) ? self::render_info( $id ) : '';
	}

	public static function sc_map( $atts ) {
		$a  = shortcode_atts( array( 'id' => 0, 'layout' => '' ), $atts, 'hmb_map' );
		$id = (int) $a['id'];
		if ( ! self::usable( $id ) ) {
			return '';
		}
		$s      = self::settings( $id );
		$layout = in_array( $a['layout'], array( 'side', 'below' ), true ) ? $a['layout'] : $s['layout'];
		return '<div class="hmb-layout hmb-layout-' . esc_attr( $layout ) . '">' . self::render_image( $id ) . self::render_info( $id ) . '</div>';
	}

	private static function render_image( $id ) {
		$d = self::data( $id );
		if ( ! $d['image'] ) {
			return '';
		}
		self::enqueue();
		$s    = self::settings( $id );
		$salt = get_post_field( 'post_modified_gmt', $d['image'] ) . '|' . $d['image'];
		return self::css_once( $id, $s ) . self::cached( $id, 'img', $salt, function () use ( $id ) {
			return self::build_image( $id );
		}, $s );
	}

	private static function render_info( $id ) {
		self::enqueue();
		$s = self::settings( $id );
		return self::css_once( $id, $s ) . self::cached( $id, 'info', '', function () use ( $id ) {
			return self::build_info( $id );
		}, $s );
	}

	private static function build_image( $id ) {
		$d = self::data( $id );
		$s = self::settings( $id );
		if ( ! $d['image'] ) {
			return '';
		}
		self::enqueue();

		$alt = trim( (string) get_post_meta( $d['image'], '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			$alt = get_the_title( $id );
		}
		$img_attr = array(
			'class'    => 'hmb-photo' . ( $s['eager'] ? ' skip-lazy no-lazyload' : '' ),
			'alt'      => $alt,
			'decoding' => 'async',
			'sizes'    => '(min-width:1000px) 62vw, 760px',
		);
		if ( ! $s['eager'] ) {
			$img_attr['loading'] = 'lazy';
		}
		if ( $s['eager'] ) {
			$img_attr['loading']       = 'eager';
			$img_attr['fetchpriority'] = 'high';
			$img_attr['data-no-lazy']  = '1';
		}
		$img = wp_get_attachment_image( $d['image'], 'full', false, $img_attr );

		$lines = '';
		$areas = '';
		$dots  = '';
		$pills = '';
		foreach ( $d['hotspots'] as $i => $h ) {
			$name = '' !== $h['label'] ? $h['label'] : ( '' !== $h['title'] ? $h['title'] : 'نقطه ' . ( $i + 1 ) );

			if ( ! empty( $h['line'] ) && '' !== $h['label'] ) {
				$lines .= sprintf( '<line data-i="%d" x1="%s" y1="%s" x2="%s" y2="%s" vector-effect="non-scaling-stroke"/>', $i, esc_attr( $h['x'] ), esc_attr( $h['y'] ), esc_attr( $h['lx'] ), esc_attr( $h['ly'] ) );
			}
			if ( ! empty( $h['area']['on'] ) ) {
				$areas .= sprintf(
					'<button type="button" class="hmb-area" data-i="%d" aria-label="%s" style="left:%s%%;top:%s%%;width:%s%%;height:%s%%"></button>',
					$i,
					esc_attr( $name ),
					esc_attr( $h['area']['x'] ),
					esc_attr( $h['area']['y'] ),
					esc_attr( $h['area']['w'] ),
					esc_attr( $h['area']['h'] )
				);
			}
			$dots .= sprintf( '<button type="button" class="hmb-dot" data-i="%d" aria-label="%s" style="left:%s%%;top:%s%%"></button>', $i, esc_attr( $name ), esc_attr( $h['x'] ), esc_attr( $h['y'] ) );
			if ( '' !== $h['label'] ) {
				$pills .= sprintf(
					'<button type="button" class="hmb-pill" data-i="%d" style="left:%s%%;top:%s%%">%s%s</button>',
					$i,
					esc_attr( $h['lx'] ),
					esc_attr( $h['ly'] ),
					esc_html( $h['label'] ),
					'' !== $h['sub'] ? '<small>' . esc_html( $h['sub'] ) . '</small>' : ''
				);
			}
		}

		$cls = 'hmb-wrap' . ( $s['pulse'] ? '' : ' hmb-nopulse' );
		return '<div class="' . esc_attr( $cls ) . '" data-hmb="' . (int) $id . '"' . ( $s['auto_first'] ? ' data-auto="1"' : '' ) . ' style="' . esc_attr( self::vars( $s ) ) . '">'
			. '<div class="hmb-scroll"><div class="hmb-img">' . $img
			. '<svg class="hmb-lines" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . $lines . '</svg>'
			. $areas . $dots . $pills
			. '</div></div>'
			. '<p class="hmb-hint">' . esc_html( apply_filters( 'hmb_mobile_hint', 'برای دیدن بقیه تصویر، آن را به چپ و راست بکشید.' ) ) . '</p>'
			. '</div>';
	}

	private static function badge( $n, $s ) {
		if ( $n > 0 ) {
			return array( str_replace( '{count}', self::num( $n, $s['persian'] ), $s['in_text'] ), 'ok' );
		}
		return array( $s['out_text'], 'zero' );
	}

	private static function row( $title, $url, $text, $cls ) {
		$inner = '<span class="hmb-t">' . esc_html( $title ) . '</span>'
			. ( '' !== $text ? '<span class="hmb-b ' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span>' : '' )
			. ( $url ? '<span class="hmb-go" aria-hidden="true"></span>' : '' );
		if ( $url ) {
			return '<li><a href="' . esc_url( $url ) . '">' . $inner . '</a></li>';
		}
		return '<li><div class="hmb-row">' . $inner . '</div></li>';
	}

	/** یک بلوک کامل برای یک دسته: دکمه مشاهده همه + زیردسته‌ها + محصولات */
	private static function cat_block( $slug, $h, $s, $only, $multi ) {
		$term = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}
		$html  = '';
		$link  = get_term_link( $term );
		$link  = is_wp_error( $link ) ? '' : $link;
		$total = self::count_products( $slug, $only );
		list( $btxt ) = self::badge( $total, $s );

		if ( $link ) {
			$html .= '<a class="hmb-all" href="' . esc_url( $link ) . '"><span class="hmb-t">' . esc_html( 'مشاهده همه ' . $term->name ) . '</span><span class="hmb-b">' . esc_html( $btxt ) . '</span><span class="hmb-go" aria-hidden="true"></span></a>';
		}

		if ( ! isset( $h['show_sub'] ) || ! empty( $h['show_sub'] ) ) {
			$subs = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $term->term_id, 'hide_empty' => false, 'orderby' => 'name' ) );
			if ( ! is_wp_error( $subs ) && $subs ) {
				$li = '';
				foreach ( $subs as $sub ) {
					$sl = get_term_link( $sub );
					list( $t, $c ) = self::badge( self::count_products( $sub->slug, $only ), $s );
					$li .= self::row( $sub->name, is_wp_error( $sl ) ? '' : $sl, $t, $c );
				}
				$html .= '<div class="hmb-sub">' . esc_html( $multi ? 'زیردسته‌های ' . $term->name : 'زیردسته‌ها' ) . '</div><ul class="hmb-cats">' . $li . '</ul>';
			}
		}

		if ( ! empty( $h['show_products'] ) ) {
			$li = '';
			foreach ( self::product_ids( $slug, $only, isset( $h['max'] ) ? (int) $h['max'] : 8 ) as $pid ) {
				$p = wc_get_product( $pid );
				if ( ! $p ) {
					continue;
				}
				$li .= '<li><a href="' . esc_url( get_permalink( $pid ) ) . '">'
					. '<span class="hmb-th">' . $p->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy', 'alt' => $p->get_name() ) ) . '</span>'
					. '<span class="hmb-t">' . esc_html( $p->get_name() ) . '</span>'
					. '<span class="hmb-pr">' . wp_kses_post( $p->get_price_html() ) . '</span></a></li>';
			}
			if ( '' !== $li ) {
				$html .= '<div class="hmb-sub">' . esc_html( $multi ? 'محصولات ' . $term->name : 'محصولات' ) . '</div><ul class="hmb-prods">' . $li . '</ul>';
			}
		}

		return array( 'html' => $html, 'name' => $term->name );
	}

	private static function build_info( $id ) {
		$d = self::data( $id );
		$s = self::settings( $id );
		self::enqueue();

		$has_wc = function_exists( 'WC' ) && taxonomy_exists( 'product_cat' );
		$only   = (int) $s['only_instock'];
		$cards  = '';

		foreach ( $d['hotspots'] as $i => $h ) {
			$body  = '';
			$title = '';

			/* --- دسته‌بندی‌های انتخاب‌شده برای این نقطه (هر تعداد، داینامیک) --- */
			$cats = ( isset( $h['cats'] ) && is_array( $h['cats'] ) ) ? $h['cats'] : array();
			if ( ! $cats && ! empty( $h['cat'] ) ) {
				$cats = array( $h['cat'] );
			}
			if ( $has_wc ) {
				$multi = count( $cats ) > 1;
				foreach ( $cats as $slug ) {
					$blk = self::cat_block( $slug, $h, $s, $only, $multi );
					if ( $blk ) {
						$body .= '<div class="hmb-block">' . $blk['html'] . '</div>';
						if ( ! $multi ) {
							$title = $blk['name'];
						}
					}
				}
			}

			/* --- آیتم‌های اضافه (دستی یا دسته‌های دیگر) --- */
			$li = '';
			foreach ( $h['items'] as $it ) {
				$t   = $it['title'];
				$url = $it['url'];
				$txt = '';
				$cls = 'ok';
				if ( 'cat' === $it['mode'] ) {
					$term = ( $has_wc && '' !== $it['slug'] ) ? get_term_by( 'slug', $it['slug'], 'product_cat' ) : false;
					if ( ! $term || is_wp_error( $term ) ) {
						continue;
					}
					if ( '' === $t ) {
						$t = $term->name;
					}
					if ( '' === $url ) {
						$l   = get_term_link( $term );
						$url = is_wp_error( $l ) ? '' : $l;
					}
					list( $txt, $cls ) = self::badge( self::count_products( $it['slug'], $only ), $s );
				} else {
					$txt = $it['text'];
					if ( '' === $t ) {
						continue;
					}
				}
				$li .= self::row( $t, $url, $txt, $cls );
			}
			if ( '' !== $li ) {
				$body .= '<ul class="hmb-cats hmb-extra">' . $li . '</ul>';
			}

			$hidden = ( $s['auto_first'] && 0 === $i ) ? '' : ' hidden';
			$head   = '' !== $h['title'] ? $h['title'] : ( '' !== $title ? $title : $h['label'] );
			$cards .= '<div class="hmb-card" data-i="' . (int) $i . '"' . $hidden . '>'
				. ( '' !== $head ? '<h3>' . esc_html( $head ) . '</h3>' : '' )
				. ( '' !== $h['desc'] ? '<p>' . esc_html( $h['desc'] ) . '</p>' : '' )
				. $body
				. '</div>';
		}

		$show_empty = $s['show_empty'] && '' !== $s['empty_text'];
		$open       = $s['auto_first'] || $show_empty;
		$attrs      = ( $s['scroll_mobile'] ? ' data-scroll="1"' : '' )
			. ( $show_empty ? ' data-empty="1"' : '' )
			. ( $s['close_btn'] ? ' data-close="1"' : '' )
			. ( $open ? '' : ' hidden' );

		return '<div class="hmb-info" data-hmb-for="' . (int) $id . '"' . $attrs . ' aria-live="polite" style="' . esc_attr( self::vars( $s ) ) . '">'
			. ( $s['close_btn'] ? '<button type="button" class="hmb-close" aria-label="بستن">&times;</button>' : '' )
			. $cards
			. ( $show_empty ? '<p class="hmb-empty"' . ( $s['auto_first'] ? ' hidden' : '' ) . '>' . esc_html( $s['empty_text'] ) . '</p>' : '' )
			. '</div>';
	}
}

HMB::init();

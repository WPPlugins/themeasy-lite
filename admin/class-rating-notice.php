<?php
/**
 * Rating notice: one dismissible request for a review, on the Themeasy page of the Free build.
 *
 * Fourteen days after the first load of the plugin's screens, the Themeasy page shows a single
 * notice that links to the plugin's review form on wordpress.org. "Leave a review", "I already
 * did" and "Dismiss" all end it for good: the answer is stored and nothing brings the notice
 * back. "Leave a review" stores it and sends the visitor on to the review form, the only address
 * the notice reaches, and it is the visitor's own click: nothing is sent to Themeasy, nothing is
 * counted, and no review is offered anything in return.
 *
 * Only Welcome_Page::init() hooks it. The clock and the answer live in one option that the
 * plugin's uninstall cleanup deletes.
 *
 * @package Themeasy\Admin
 * @since 1.3.2
 */

namespace Themeasy\Admin;

defined( 'ABSPATH' ) || exit;

class Rating_Notice {
  /** The one option: the time of the first load of the plugin's screens, and the answer given. */
  public const OPTION = 'themeasy_rating_notice';

  /** The admin-post action that stores the answer. */
  private const ACTION = 'themeasy_rating_notice';

  /** The Themeasy page, the only screen that shows the notice. */
  private const SCREEN_ID = 'toplevel_page_themeasy';

  /** Where a review of the plugin is written. */
  private const REVIEW_URL = 'https://wordpress.org/support/plugin/themeasy-lite/reviews/#new-post';

  /** The answers that end the notice: the review link, "I already did" and "Dismiss". */
  private const ANSWERS = ['review', 'done', 'dismiss'];

  /**
   * Register the clock, the notice and the answer.
   *
   * @return void
   */
  public static function init(): void {
    // The clock starts on the first load of the screens a new or updated site meets first, so
    // no other admin request reads the option.
    add_action( 'load-plugins.php', [__CLASS__, 'start_clock'] );
    add_action( 'load-' . self::SCREEN_ID, [__CLASS__, 'start_clock'] );
    add_action( 'admin_notices', [__CLASS__, 'render'] );
    add_action( 'admin_post_' . self::ACTION, [__CLASS__, 'handle_answer'] );
  }

  /**
   * Note the time of the first load of the plugin's screens, once.
   *
   * @return void
   */
  public static function start_clock(): void {
    if ( !current_user_can( 'manage_options' ) || false !== get_option( self::OPTION ) ) {
      return;
    }

    add_option( self::OPTION, ['since' => time(), 'answer' => ''], '', false );
  }

  /**
   * Whether the notice is due: the clock has run fourteen days and no answer ended it.
   *
   * @return bool
   */
  public static function is_due(): bool {
    $state = get_option( self::OPTION );

    if ( !is_array( $state ) || !empty( $state['answer'] ) || empty( $state['since'] ) ) {
      return false;
    }

    return time() >= (int) $state['since'] + 14 * DAY_IN_SECONDS;
  }

  /**
   * Print the notice on the Themeasy page.
   *
   * @return void
   */
  public static function render(): void {
    $screen = get_current_screen();

    if ( !$screen || self::SCREEN_ID !== $screen->id || !current_user_can( 'manage_options' ) || !self::is_due() ) {
      return;
    }
    ?>
    <div class="notice notice-info themeasy-rating-notice">
      <p><strong><?php esc_html_e( 'How is Themeasy Lite working for you?', 'themeasy-lite' ); ?></strong></p>
      <p><?php esc_html_e( 'If it has been useful, an honest review on WordPress.org helps other people who build with Elementor find it. It takes about a minute.', 'themeasy-lite' ); ?></p>
      <p class="themeasy-rating-notice__actions">
        <a class="button button-primary" href="<?php echo esc_url( self::answer_url( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'themeasy-lite' ); ?></a>
        <a class="button" href="<?php echo esc_url( self::answer_url( 'done' ) ); ?>"><?php esc_html_e( 'I already did', 'themeasy-lite' ); ?></a>
        <a class="button-link" href="<?php echo esc_url( self::answer_url( 'dismiss' ) ); ?>"><?php esc_html_e( 'Dismiss', 'themeasy-lite' ); ?></a>
      </p>
    </div>
    <?php
  }

  /**
   * The address that stores an answer.
   *
   * @param string $answer One of ANSWERS.
   * @return string
   */
  private static function answer_url( string $answer ): string {
    return wp_nonce_url(
      add_query_arg( ['action' => self::ACTION, 'answer' => $answer], admin_url( 'admin-post.php' ) ),
      self::ACTION
    );
  }

  /**
   * Let wordpress.org through wp_safe_redirect(), for the answer that sends the visitor to the review form.
   *
   * @param string[] $hosts The hosts a safe redirect may reach.
   * @return string[]
   */
  public static function allow_review_host( array $hosts ): array {
    $hosts[] = 'wordpress.org';

    return $hosts;
  }

  /**
   * Store the answer, then send the visitor to the review form ("Leave a review") or back to the page
   * the answer was given on. Leaving a review ends the notice the same way "I already did" does.
   *
   * @return void
   */
  public static function handle_answer(): void {
    check_admin_referer( self::ACTION );

    if ( !current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You are not allowed to do this.', 'themeasy-lite' ), '', ['response' => 403] );
    }

    $answer = isset( $_GET['answer'] ) ? sanitize_key( wp_unslash( $_GET['answer'] ) ) : '';

    if ( in_array( $answer, self::ANSWERS, true ) ) {
      $state = get_option( self::OPTION );
      $since = is_array( $state ) && !empty( $state['since'] ) ? (int) $state['since'] : time();

      update_option( self::OPTION, ['since' => $since, 'answer' => 'review' === $answer ? 'done' : $answer], false );
    }

    if ( 'review' === $answer ) {
      add_filter( 'allowed_redirect_hosts', [__CLASS__, 'allow_review_host'] );
      wp_safe_redirect( self::REVIEW_URL );
      exit;
    }

    $back = wp_get_referer();

    wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=themeasy' ) );
    exit;
  }
}

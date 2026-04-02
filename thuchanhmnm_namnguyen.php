<?php
/**
 * Plugin Name: ThucHanhMNM NamNguyen
 * Description: Bai thuc hanh LearnPress: notification bar, shortcode thong tin khoa hoc, va custom CSS nut Enroll/Finish Course.
 * Version: 1.0.0
 * Author: namnguyen
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'THMNM_NamNguyen_Plugin' ) ) {
	/**
	 * Luồng hoạt động tổng quan:
	 * 1) Hook wp_body_open để hiển thị thanh thông báo trên trang khóa học.
	 * 2) Tự chèn khối thông tin khóa học vào layout LearnPress (modern/classic).
	 * 3) Giữ shortcode lp_course_info để dùng thủ công khi cần.
	 * 4) Hook wp_head để chèn CSS đổi màu nút Enroll và Finish Course.
	 */
	class THMNM_NamNguyen_Plugin {
		public function __construct() {
			// Hiển thị thanh thông báo ở đầu trang.
			add_action( 'wp_body_open', array( $this, 'render_notification_bar' ) );
			// Shortcode thủ công cho bài viết/trang bất kỳ.
			add_shortcode( 'lp_course_info', array( $this, 'shortcode_course_info' ) );
			// Tự chèn thông tin vào đúng layout LearnPress đang dùng.
			add_filter( 'learn-press/single-course/modern/section_left', array( $this, 'inject_info_into_modern_section_left' ), 20, 3 );
			add_filter( 'learn-press/single-course/classic/content-left/sections', array( $this, 'inject_info_into_classic_content_left' ) );
			// Chèn CSS tùy biến màu nút trên frontend.
			add_action( 'wp_head', array( $this, 'inject_custom_css' ) );
			// In lại CSS ở footer để ưu tiên cao hơn stylesheet của theme/plugin.
			add_action( 'wp_footer', array( $this, 'inject_custom_css' ), 99 );
		}

		/**
		 * Chỉ hiển thị trên trang chi tiết khóa học LearnPress.
		 */
		public function render_notification_bar() {
			// Chỉ chạy khi LearnPress có mặt và đang ở trang chi tiết khóa học.
			if ( ! function_exists( 'learn_press_get_course' ) || ! is_singular( 'lp_course' ) ) {
				return;
			}

			$message = '';

			if ( is_user_logged_in() ) {
				// Đã đăng nhập: lấy tên hiển thị để cá nhân hóa thông báo.
				$current_user = wp_get_current_user();
				$display_name = ! empty( $current_user->display_name ) ? $current_user->display_name : $current_user->user_login;
				$message      = sprintf(
					/* translators: %s: user display name */
					esc_html__( 'Chào %s, bạn đã sẵn sàng bắt đầu bài học hôm nay chưa?', 'thuchanhmnm-namnguyen' ),
					esc_html( $display_name )
				);
			} else {
				// Chưa đăng nhập: hiển thị thông báo chung.
				$message = esc_html__( 'Đăng nhập để lưu tiến độ học tập!', 'thuchanhmnm-namnguyen' );
			}

			echo '<div class="thmnm-notification-bar" role="status" aria-live="polite">' . $message . '</div>';
		}

		/**
		 * Shortcode thủ công: [lp_course_info id="xxx"]
		 * Dùng khi muốn hiển thị trên bài viết/trang không phải trang khóa học LearnPress.
		 */
		public function shortcode_course_info( $atts ) {
			// Bảo vệ trường hợp website chưa kích hoạt LearnPress.
			if ( ! function_exists( 'learn_press_get_course' ) ) {
				return '<p>' . esc_html__( 'LearnPress chưa được kích hoạt.', 'thuchanhmnm-namnguyen' ) . '</p>';
			}

			$atts = shortcode_atts(
				array(
					'id' => 0,
				),
				$atts,
				'lp_course_info'
			);

			$course_id = absint( $atts['id'] );
			// ID phải là số dương.
			if ( $course_id <= 0 ) {
				return '<p>' . esc_html__( 'Vui lòng truyền ID khóa học hợp lệ.', 'thuchanhmnm-namnguyen' ) . '</p>';
			}

			$course = learn_press_get_course( $course_id );
			// ID hợp lệ nhưng không tồn tại khóa học.
			if ( ! $course ) {
				return '<p>' . esc_html__( 'Không tìm thấy khóa học.', 'thuchanhmnm-namnguyen' ) . '</p>';
			}

			return $this->build_course_info_html( $course, $course_id );
		}


		/**
		 * Chèn khối thông tin vào section trái của layout modern.
		 * Filter gốc: learn-press/single-course/modern/section_left
		 */
		public function inject_info_into_modern_section_left( $section, $course, $user ) {
			if ( ! is_array( $section ) || ! $course ) {
				return $section;
			}

			$course_id  = method_exists( $course, 'get_id' ) ? (int) $course->get_id() : 0;
			$info_html  = $this->build_course_info_html( $course, $course_id );
			$section    = $this->insert_after_key( $section, 'curriculum', 'thmnm_course_info', $info_html );

			return $section;
		}

		/**
		 * Chèn khối thông tin vào phần nội dung bên trái của layout classic.
		 * Filter gốc: learn-press/single-course/classic/content-left/sections
		 */
		public function inject_info_into_classic_content_left( $section ) {
			if ( ! is_array( $section ) || ! function_exists( 'learn_press_get_course' ) ) {
				return $section;
			}

			$course = learn_press_get_course();
			if ( ! $course || ! method_exists( $course, 'get_id' ) ) {
				return $section;
			}

			$info_html = $this->build_course_info_html( $course, (int) $course->get_id() );
			$section   = $this->insert_after_key( $section, 'course_tabs', 'thmnm_course_info', $info_html );

			return $section;
		}

		/**
		 * Chèn một phần tử vào mảng sau một khóa đã cho.
		 */
		private function insert_after_key( array $items, string $after_key, string $new_key, $new_value ): array {
			$result = array();
			$inserted = false;

			foreach ( $items as $key => $value ) {
				$result[ $key ] = $value;

				if ( $key === $after_key ) {
					$result[ $new_key ] = $new_value;
					$inserted           = true;
				}
			}

			if ( ! $inserted ) {
				$result[ $new_key ] = $new_value;
			}

			return $result;
		}

		/**
		 * Tạo HTML thông tin khóa học dùng chung cho:
		 * - shortcode thủ công
		 * - cơ chế tự chèn vào layout LearnPress
		 */
		private function build_course_info_html( $course, $course_id ) {
			$lesson_post_type = defined( 'LP_LESSON_CPT' ) ? LP_LESSON_CPT : 'lp_lesson';
			$total_lessons    = (int) $course->count_items( $lesson_post_type, true );
			$duration         = (string) $course->get_duration();
			$duration         = '' !== trim( $duration ) ? $duration : esc_html__( 'Đang cập nhật', 'thuchanhmnm-namnguyen' );
			$user_status      = $this->get_user_course_status( $course_id );

			ob_start();
			?>
			<div class="thmnm-course-info">
				<h3><?php esc_html_e( 'Thông tin khóa học', 'thuchanhmnm-namnguyen' ); ?></h3>
				<ul>
					<li><strong><?php esc_html_e( 'Số bài học:', 'thuchanhmnm-namnguyen' ); ?></strong> <?php echo esc_html( (string) $total_lessons ); ?></li>
					<li><strong><?php esc_html_e( 'Tổng thời gian dự kiến:', 'thuchanhmnm-namnguyen' ); ?></strong> <?php echo esc_html( $duration ); ?></li>
					<li><strong><?php esc_html_e( 'Trạng thái học viên:', 'thuchanhmnm-namnguyen' ); ?></strong> <?php echo esc_html( $user_status ); ?></li>
				</ul>
			</div>
			<?php
			return ob_get_clean();
		}

		/**
		 * Trạng thái: Đã đăng ký / Chưa đăng ký / Đã hoàn thành.
		 */
		private function get_user_course_status( $course_id ) {
			// Chưa đăng nhập thì mặc định là chưa đăng ký.
			if ( ! is_user_logged_in() ) {
				return esc_html__( 'Chưa đăng ký', 'thuchanhmnm-namnguyen' );
			}

			$user_id = get_current_user_id();
			$lp_user = function_exists( 'learn_press_get_user' ) ? learn_press_get_user( $user_id ) : null;

			if ( ! $lp_user ) {
				return esc_html__( 'Chưa đăng ký', 'thuchanhmnm-namnguyen' );
			}

			// Ưu tiên kiểm tra đã hoàn thành trước, sau đó mới đến đã đăng ký.
			if ( method_exists( $lp_user, 'has_finished_course' ) && $lp_user->has_finished_course( (int) $course_id ) ) {
				return esc_html__( 'Đã hoàn thành', 'thuchanhmnm-namnguyen' );
			}

			if ( method_exists( $lp_user, 'has_enrolled_course' ) && $lp_user->has_enrolled_course( (int) $course_id ) ) {
				return esc_html__( 'Đã đăng ký', 'thuchanhmnm-namnguyen' );
			}

			return esc_html__( 'Chưa đăng ký', 'thuchanhmnm-namnguyen' );
		}

		/**
		 * Đổi màu nút Enroll và Finish Course theo màu nhận diện.
		 */
		public function inject_custom_css() {
			static $printed = false;
			if ( $printed ) {
				return;
			}

			// Không chèn style nếu LearnPress không hoạt động.
			if ( ! function_exists( 'learn_press_get_course' ) ) {
				return;
			}

			$printed = true;
			?>
			<style id="thmnm-lp-brand-style">
				.thmnm-notification-bar {
					position: sticky;
					top: 0;
					left: 0;
					z-index: 9999;
					width: 100%;
					padding: 10px 16px;
					text-align: center;
					font-weight: 600;
					background: #0ea44b;
					color: #ffffff;
				}

				.thmnm-course-info {
					border: 1px solid #e5e7eb;
					background: #ffffff;
					padding: 16px;
					margin: 16px 0;
					border-radius: 10px;
				}

				.thmnm-course-info h3 {
					margin: 0 0 10px;
				}

				.thmnm-course-info ul {
					margin: 0;
					padding-left: 18px;
				}

				/* Nút Enroll: xanh ngọc */
				.learn-press-course .lp-button.enroll-course,
				.learn-press-course .lp-button.button-enroll-course,
				.learn-press-course .lp-button.course-enroll,
				.learn-press-course .learn-press-course-buttons .lp-enroll-button,
				.lp-single-course .lp-button.enroll-course,
				.lp-single-course .lp-button.button-enroll-course,
				.lp-single-course .lp-button.course-enroll,
				.lp-single-course .lp-form.form-button-enroll-course .lp-button,
				body .lp-single-course .course-summary-sidebar .lp-form.form-button-enroll-course .lp-button,
				.learn-press-course a[href*="enroll-course"] {
					background: #14b8a6 !important;
					background-color: #14b8a6 !important;
					background-image: none !important;
					border-color: #14b8a6 !important;
					color: #ffffff !important;
					box-shadow: none !important;
				}

				/* Nút Finish Course: xanh dương */
				.lp-button.lp-btn-finish-course,
				button.lp-button.lp-btn-finish-course,
				.lp-form.form-button-finish-course .lp-button.lp-btn-finish-course,
				.lp-button.btn-finish-course,
				button.lp-button.btn-finish-course,
				.learn-press-course .lp-button.finish-course,
				.learn-press-course .lp-button.button-finish-course,
				.learn-press-course .learn-press-course-buttons .lp-finish-course,
				.learn-press-course button[name="finish-course"],
				.lp-single-course .lp-form.form-button-finish-course .lp-button,
				.lp-single-course .lp-button.lp-btn-finish-course,
				.lp-single-course button.lp-btn-finish-course,
				body .lp-single-course .course-summary-sidebar .lp-form.form-button-finish-course .lp-button,
				body .lp-single-course .course-summary-sidebar .lp-button.lp-btn-finish-course {
					background: #2563eb !important;
					background-color: #2563eb !important;
					background-image: none !important;
					border-color: #2563eb !important;
					color: #ffffff !important;
					box-shadow: none !important;
				}

				.lp-button.lp-btn-finish-course:hover,
				.lp-button.lp-btn-finish-course:focus,
				button.lp-button.lp-btn-finish-course:hover,
				button.lp-button.lp-btn-finish-course:focus,
				.lp-form.form-button-finish-course .lp-button.lp-btn-finish-course:hover,
				.lp-form.form-button-finish-course .lp-button.lp-btn-finish-course:focus {
					background: #1d4ed8 !important;
					background-color: #1d4ed8 !important;
					background-image: none !important;
					border-color: #1d4ed8 !important;
					color: #ffffff !important;
				}

				.learn-press-course .lp-button.enroll-course:hover,
				.learn-press-course .lp-button.button-enroll-course:hover,
				.learn-press-course .lp-button.course-enroll:hover,
				.learn-press-course .lp-button.finish-course:hover,
				.learn-press-course .lp-button.button-finish-course:hover {
					opacity: 0.92;
				}
			</style>
			<?php
		}
	}

	new THMNM_NamNguyen_Plugin();
}

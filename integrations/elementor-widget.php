<?php
/**
 * The Elementor widget "Weaxen Form".
 *
 * @package WeaxenForms
 */

namespace WeaxenForms\Integrations;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WeaxenForms\Admin;
use WeaxenForms\Elementor;
use WeaxenForms\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Class Elementor_Widget
 */
class Elementor_Widget extends Widget_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'weaxen_form';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Weaxen Form', 'weaxen-forms' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'form', 'contact', 'subscribe', 'weaxen', 'newsletter' );
	}

	/**
	 * Styles needed.
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'wxfo-front' );
	}

	/**
	 * Scripts needed.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( 'wxfo-front' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section( 'wxfo_content', array( 'label' => __( 'Form', 'weaxen-forms' ) ) );
		$this->add_control( 'form_id', array( 'label' => __( 'Form', 'weaxen-forms' ), 'type' => Controls_Manager::SELECT, 'options' => Elementor::choices(), 'default' => '' ) );
		$this->add_control( 'wxfo_new', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => '<a href="' . esc_url( Admin::url( Admin::SLUG, array( 'new' => 1 ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Create a new form', 'weaxen-forms' ) . '</a>', 'content_classes' => 'elementor-descriptor' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'wxfo_s_form', array( 'label' => __( 'Form layout', 'weaxen-forms' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'gap', array( 'label' => __( 'Space between fields', 'weaxen-forms' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'wxfo_s_label', array( 'label' => __( 'Labels', 'weaxen-forms' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'label_color', array( 'label' => __( 'Colour', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-label: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'label_type', 'selector' => '{{WRAPPER}} .wxfo-field > label, {{WRAPPER}} .wxfo-group legend' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'wxfo_s_input', array( 'label' => __( 'Fields', 'weaxen-forms' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'input_text', array( 'label' => __( 'Text colour', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-input-text: {{VALUE}};' ) ) );
		$this->add_control( 'input_bg', array( 'label' => __( 'Background', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-input-bg: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'input_type', 'selector' => '{{WRAPPER}} .wxfo-form input, {{WRAPPER}} .wxfo-form select, {{WRAPPER}} .wxfo-form textarea' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'input_border', 'selector' => '{{WRAPPER}} .wxfo-form input[type=text], {{WRAPPER}} .wxfo-form input[type=email], {{WRAPPER}} .wxfo-form input[type=tel], {{WRAPPER}} .wxfo-form input[type=number], {{WRAPPER}} .wxfo-form input[type=date], {{WRAPPER}} .wxfo-form select, {{WRAPPER}} .wxfo-form textarea' ) );
		$this->add_control( 'input_radius', array( 'label' => __( 'Corner radius', 'weaxen-forms' ), 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 40 ) ), 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'input_pad', array( 'label' => __( 'Padding', 'weaxen-forms' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wxfo-form input[type=text], {{WRAPPER}} .wxfo-form input[type=email], {{WRAPPER}} .wxfo-form input[type=tel], {{WRAPPER}} .wxfo-form input[type=number], {{WRAPPER}} .wxfo-form input[type=date], {{WRAPPER}} .wxfo-form select, {{WRAPPER}} .wxfo-form textarea' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'wxfo_s_button', array( 'label' => __( 'Button', 'weaxen-forms' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'btn_align', array( 'label' => __( 'Alignment', 'weaxen-forms' ), 'type' => Controls_Manager::CHOOSE, 'options' => array( 'left' => array( 'title' => __( 'Left', 'weaxen-forms' ), 'icon' => 'eicon-text-align-left' ), 'center' => array( 'title' => __( 'Centre', 'weaxen-forms' ), 'icon' => 'eicon-text-align-center' ), 'right' => array( 'title' => __( 'Right', 'weaxen-forms' ), 'icon' => 'eicon-text-align-right' ) ), 'selectors' => array( '{{WRAPPER}} .wxfo-actions' => 'text-align: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'btn_type', 'selector' => '{{WRAPPER}} .wxfo-submit' ) );
		$this->start_controls_tabs( 'btn_tabs' );
		$this->start_controls_tab( 'btn_normal', array( 'label' => __( 'Normal', 'weaxen-forms' ) ) );
		$this->add_control( 'btn_color', array( 'label' => __( 'Text colour', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-btn-text: {{VALUE}};' ) ) );
		$this->add_control( 'btn_bg', array( 'label' => __( 'Background', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-primary: {{VALUE}};' ) ) );
		$this->end_controls_tab();
		$this->start_controls_tab( 'btn_hover', array( 'label' => __( 'Hover', 'weaxen-forms' ) ) );
		$this->add_control( 'btn_color_h', array( 'label' => __( 'Text colour', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-submit:hover' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'btn_bg_h', array( 'label' => __( 'Background', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-submit:hover' => 'background: {{VALUE}};' ) ) );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_responsive_control( 'btn_pad', array( 'label' => __( 'Padding', 'weaxen-forms' ), 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .wxfo-submit' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'wxfo_s_msg', array( 'label' => __( 'Messages', 'weaxen-forms' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'err_color', array( 'label' => __( 'Error colour', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-form' => '--wxfo-error: {{VALUE}};' ) ) );
		$this->add_control( 'ok_bg', array( 'label' => __( 'Success background', 'weaxen-forms' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .wxfo-status.is-ok, {{WRAPPER}} .wxfo-done' => 'background: {{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	/**
	 * Output.
	 *
	 * @return void
	 */
	protected function render() {
		$id = (int) $this->get_settings_for_display( 'form_id' );

		if ( $id < 1 ) {
			echo '<p class="wxfo-note"><em>' . esc_html__( 'Choose a form in the widget settings.', 'weaxen-forms' ) . '</em></p>';

			return;
		}

		// WordPress.Security.EscapeOutput: Renderer builds and escapes the whole form.
		echo Renderer::render( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

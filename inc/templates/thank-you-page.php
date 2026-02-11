<?php
/**
 * Thank You Page Template
 * 
 * This template displays payment completion information from NewebPay
 * 
 * Available variables:
 * - $donation: Donation object
 * - $payment: Payment object (may be null)
 * - $receipt: Receipt object (may be null)
 * - $decrypted_data: Decrypted NewebPay data (may be null)
 * - $newebpay_params: Raw NewebPay parameters
 * - $is_success: Boolean indicating success
 * - $is_failure: Boolean indicating failure
 */

if (!defined('ABSPATH')) {
	exit;
}
?>
<div class="wp-donate-thank-you-page">
	<style>
		body{
			padding:0!important;
		}

		.wp-donate-thank-you-page {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif;
			margin: 20px 0;
		}
		.wp-donate-thank-you-page .container {
			max-width: 900px;
			width: 100%;
			margin: 0 auto;
			background: white;
			border-radius: 16px;
			box-shadow: 0 20px 60px rgba(0,0,0,0.3);
			overflow: hidden;
		}
		.header {
			background: <?php echo $is_success ? 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)' : 'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)'; ?>;
			color: white;
			padding: 40px;
			text-align: center;
		}
		.status-icon {
			font-size: 80px;
			margin-bottom: 20px;
			line-height: 1;
		}
		.header h1 {
			font-size: 32px;
			font-weight: 600;
			margin-bottom: 10px;
		}
		.header p {
			font-size: 16px;
			opacity: 0.9;
		}
		.content {
			padding: 40px;
		}
		.info-section {
			background: #f8f9fa;
			border-radius: 8px;
			padding: 24px;
			margin-bottom: 24px;
			border-left: 4px solid <?php echo $is_success ? '#28a745' : '#dc3545'; ?>;
		}
		.info-section h2 {
			font-size: 20px;
			font-weight: 600;
			margin-bottom: 20px;
			color: #333;
		}
		.info-row {
			display: flex;
			justify-content: space-between;
			align-items: flex-start;
			padding: 12px 0;
			border-bottom: 1px solid #e0e0e0;
		}
		.info-row:last-child {
			border-bottom: none;
		}
		.info-label {
			font-weight: 600;
			color: #666;
			min-width: 140px;
		}
		.info-value {
			color: #333;
			text-align: right;
			flex: 1;
			word-break: break-word;
		}
		.info-value a {
			color: #667eea;
			text-decoration: none;
		}
		.info-value a:hover {
			text-decoration: underline;
		}
		.newebpay-params {
			margin-top: 30px;
			padding-top: 30px;
			border-top: 2px solid #e0e0e0;
		}
		.newebpay-params h3 {
			font-size: 16px;
			font-weight: 600;
			margin-bottom: 16px;
			color: #666;
			text-transform: uppercase;
			letter-spacing: 0.5px;
		}
		.param-item {
			font-family: 'Courier New', monospace;
			font-size: 13px;
			color: #666;
			padding: 8px 0;
			border-bottom: 1px solid #f0f0f0;
			word-break: break-all;
		}
		.param-item:last-child {
			border-bottom: none;
		}
		.param-item strong {
			color: #333;
			margin-right: 8px;
		}
		.error-message {
			background: #fff3cd;
			border: 1px solid #ffc107;
			border-radius: 4px;
			padding: 12px;
			margin-top: 12px;
			color: #856404;
		}
		.success-message {
			background: #d4edda;
			border: 1px solid #c3e6cb;
			border-radius: 4px;
			padding: 12px;
			margin-top: 12px;
			color: #155724;
		}
		@media (max-width: 768px) {
			.container {
				border-radius: 0;
			}
			.header {
				padding: 30px 20px;
			}
			.content {
				padding: 24px;
			}
			.info-row {
				flex-direction: column;
			}
			.info-label {
				margin-bottom: 4px;
			}
			.info-value {
				text-align: left;
			}
		}
	</style>
	<div class="container">
		<div class="header">
			<div class="status-icon">
				<?php echo $is_success ? '✓' : '✗'; ?>
			</div>
			<h1><?php echo $is_success ? \esc_html__('付款成功！', 'wp_donate') : \esc_html__('付款失敗', 'wp_donate'); ?></h1>
			<p><?php echo $is_success ? \esc_html__('感謝您的捐款，您的善心將幫助更多人', 'wp_donate') : \esc_html__('很抱歉，付款過程中發生問題', 'wp_donate'); ?></p>
		</div>

		<div class="content">
			<!-- 捐款資訊 -->
			<div class="info-section">
				<h2><?php echo \esc_html__('捐款資訊', 'wp_donate'); ?></h2>
				<div class="info-row">
					<span class="info-label"><?php echo \esc_html__('捐款編號', 'wp_donate'); ?></span>
					<span class="info-value"><?php echo \esc_html($donation->donation_no); ?></span>
				</div>
				<div class="info-row">
					<span class="info-label"><?php echo \esc_html__('捐款人姓名', 'wp_donate'); ?></span>
					<span class="info-value"><?php echo \esc_html($donation->donor_name); ?></span>
				</div>
				<div class="info-row">
					<span class="info-label"><?php echo \esc_html__('Email', 'wp_donate'); ?></span>
					<span class="info-value"><?php echo \esc_html($donation->donor_email); ?></span>
				</div>
				<div class="info-row">
					<span class="info-label"><?php echo \esc_html__('捐款金額', 'wp_donate'); ?></span>
					<span class="info-value"><strong style="color: #667eea; font-size: 18px;">NT$ <?php echo \number_format($donation->amount); ?></strong></span>
				</div>
				<div class="info-row">
					<span class="info-label"><?php echo \esc_html__('捐款日期', 'wp_donate'); ?></span>
					<span class="info-value"><?php echo \esc_html($donation->donation_date); ?></span>
				</div>
			</div>

			<!-- 支付資訊 -->
			<?php if ($payment) : ?>
				<div class="info-section">
					<h2><?php echo \esc_html__('支付資訊', 'wp_donate'); ?></h2>
					<?php if (!empty($payment->trade_no)) : ?>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('交易序號', 'wp_donate'); ?></span>
							<span class="info-value"><strong><?php echo \esc_html($payment->trade_no); ?></strong></span>
						</div>
					<?php endif; ?>
					<?php if (!empty($payment->payment_type)) : ?>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('付款方式', 'wp_donate'); ?></span>
							<span class="info-value"><?php echo \esc_html($payment->payment_type); ?></span>
						</div>
					<?php endif; ?>
					<?php if (!empty($payment->paid_at)) : ?>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('付款時間', 'wp_donate'); ?></span>
							<span class="info-value"><?php echo \esc_html($payment->paid_at); ?></span>
						</div>
					<?php endif; ?>
					<?php if ($is_failure && !empty($payment->failure_reason)) : ?>
						<div class="error-message">
							<strong><?php echo \esc_html__('失敗原因：', 'wp_donate'); ?></strong>
							<?php echo \esc_html($payment->failure_reason); ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- 收據資訊 -->
			<?php if ($receipt) : ?>
				<div class="info-section">
					<h2><?php echo \esc_html__('收據資訊', 'wp_donate'); ?></h2>
					<?php if (!empty($receipt->receipt_no)) : ?>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('收據編號', 'wp_donate'); ?></span>
							<span class="info-value"><?php echo \esc_html($receipt->receipt_no); ?></span>
						</div>
					<?php endif; ?>
					<?php if (!empty($receipt->pdf_url)) : ?>
						<div class="info-row">
							<span class="info-label"><?php echo \esc_html__('收據下載', 'wp_donate'); ?></span>
							<span class="info-value">
								<a href="<?php echo \esc_url($receipt->pdf_url); ?>" target="_blank" style="background: #667eea; color: white; padding: 8px 16px; border-radius: 4px; text-decoration: none; display: inline-block;">
									<?php echo \esc_html__('下載 PDF 收據', 'wp_donate'); ?>
								</a>
							</span>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

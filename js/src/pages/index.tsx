import ReportsPage from '@/pages/wp-donate/ReportsPage'
import DonationDetailsPage from '@/pages/wp-donate/DonationDetailsPage'
import PDFTemplatePage from '@/pages/wp-donate/PDFTemplatePage'
import SubscriptionListPage from '@/pages/wp-donate/SubscriptionListPage'

function DefaultPage() {
	const root = document.querySelector('#my_app') as HTMLElement | null
	
	// Try both camelCase and kebab-case
	const page = root?.dataset?.wpDonatePage || root?.getAttribute('data-wp-donate-page') || ''

	console.log('WP Donate: Page detected:', page, 'Root:', root)

	if (page === 'reports') return <ReportsPage />
	if (page === 'details') return <DonationDetailsPage />
	if (page === 'pdf-template') return <PDFTemplatePage />
	if (page === 'subscriptions') return <SubscriptionListPage />

	// Fallback (front-end / other screens)
	return (
		<div className="p-6">
			<h2 className="text-xl font-semibold mb-2">WP Donate</h2>
			<p className="text-sm text-gray-600">
				此頁目前沒有指定 UI（data-wp-donate-page: {page || '未設定'}）。
			</p>
			{root && (
				<div className="mt-2 text-xs text-gray-400">
					Debug: dataset = {JSON.stringify(root.dataset)}
				</div>
			)}
		</div>
	)
}

export default DefaultPage

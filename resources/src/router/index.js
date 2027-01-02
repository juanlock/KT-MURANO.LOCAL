import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { moduleKeyForPath } from '../config/modules';
import { superAdminOnlyPaths } from '../lib/superAdminMenu';
import { start as progressStart, done as progressDone } from '../lib/progress';
import { autoOpenPath, recordVisit, startPageOpened, markStartPageOpened, pageOptions } from '../lib/startPage';
import { setPageTitle } from '../lib/docTitle';
import { installNavKind } from '../composables/useListState';
import { getActingCompanyId } from '../lib/actingCompany';
import { useCompanyStore } from '../stores/company';
// The shell is needed on every page, so it stays in the entry bundle.
import AdminLayout from '../layouts/AdminLayout.vue';

/**
 * Every page is code-split: with ~386 pages to migrate, one bundle is not an
 * option. Verified working — an earlier `nextSibling` crash was blamed on lazy
 * routes, but the chunks load fine; the trial ran clean once the dependency
 * tree was reinstalled and a bad VNode menu label was removed.
 *
 * The wrapper makes a failed chunk fetch loud instead of surfacing later as an
 * unexplained render error.
 */
const lazy = (name, loader) => () =>
    loader().catch(err => {
        console.error(`[murano] chunk load FAILED for "${name}" — cause of any render error that follows:`, err);
        throw err;
    });

const Ping = lazy('Ping', () => import('../pages/Ping.vue'));
const PosPage = lazy('PosPage', () => import('../pages/pos/PosPage.vue'));
const Dashboard = lazy('Dashboard', () => import('../pages/Dashboard.vue'));
const HomeButtons = lazy('HomeButtons', () => import('../pages/HomeButtons.vue'));
const Brands = lazy('Brands', () => import('../pages/Brands.vue'));
const VehicleCatalog = lazy('VehicleCatalog', () => import('../pages/vehicles/VehicleCatalog.vue'));
const Categories = lazy('Categories', () => import('../pages/Categories.vue'));
const SubCategories = lazy('SubCategories', () => import('../pages/SubCategories.vue'));
const Units = lazy('Units', () => import('../pages/Units.vue'));
const SizeGuides = lazy('SizeGuides', () => import('../pages/SizeGuides.vue'));
const Currencies = lazy('Currencies', () => import('../pages/Currencies.vue'));
const Warehouses = lazy('Warehouses', () => import('../pages/Warehouses.vue'));
const NotFound = lazy('NotFound', () => import('../pages/NotFound.vue'));

// --- Reports (Wave B) ---
const DeadStockReport = lazy('DeadStockReport', () => import('../pages/reports/DeadStockReport.vue'));
const ZeroSalesReport = lazy('ZeroSalesReport', () => import('../pages/reports/ZeroSalesReport.vue'));
const NegativeStockReport = lazy('NegativeStockReport', () => import('../pages/reports/NegativeStockReport.vue'));
const ExpiryReport = lazy('ExpiryReport', () => import('../pages/reports/ExpiryReport.vue'));
const DiscountSummaryReport = lazy('DiscountSummaryReport', () => import('../pages/reports/DiscountSummaryReport.vue'));
const TaxSummaryReport = lazy('TaxSummaryReport', () => import('../pages/reports/TaxSummaryReport.vue'));
const LoyaltyPointsReport = lazy('LoyaltyPointsReport', () => import('../pages/reports/LoyaltyPointsReport.vue'));
const InactiveCustomersReport = lazy('InactiveCustomersReport', () => import('../pages/reports/InactiveCustomersReport.vue'));
const DraftInvoicesReport = lazy('DraftInvoicesReport', () => import('../pages/reports/DraftInvoicesReport.vue'));
const TopSuppliersReport = lazy('TopSuppliersReport', () => import('../pages/reports/TopSuppliersReport.vue'));
const WarrantyReport = lazy('WarrantyReport', () => import('../pages/reports/WarrantyReport.vue'));
const StockAdjustmentReport = lazy('StockAdjustmentReport', () => import('../pages/reports/StockAdjustmentReport.vue'));
const SerialSoldReport = lazy('SerialSoldReport', () => import('../pages/reports/SerialSoldReport.vue'));
const SerialAvailableReport = lazy('SerialAvailableReport', () => import('../pages/reports/SerialAvailableReport.vue'));
const SerialMovementReport = lazy('SerialMovementReport', () => import('../pages/reports/SerialMovementReport.vue'));
const SerialInventoryReport = lazy('SerialInventoryReport', () => import('../pages/reports/SerialInventoryReport.vue'));
const BatchRegisterReport = lazy('BatchRegisterReport', () => import('../pages/reports/BatchRegisterReport.vue'));
// One component serves all four payment reports; `meta.kind` selects the endpoint.
const PaymentsReport = lazy('PaymentsReport', () => import('../pages/reports/PaymentsReport.vue'));
const CustomersReport = lazy('CustomersReport', () => import('../pages/reports/CustomersReport.vue'));
const SuppliersReport = lazy('SuppliersReport', () => import('../pages/reports/SuppliersReport.vue'));
const CashRegisterReport = lazy('CashRegisterReport', () => import('../pages/reports/CashRegisterReport.vue'));
const AttendanceReport = lazy('AttendanceReport', () => import('../pages/reports/AttendanceReport.vue'));
const ServiceJobsReport = lazy('ServiceJobsReport', () => import('../pages/reports/ServiceJobsReport.vue'));
const ChecklistCompletionReport = lazy('ChecklistCompletionReport', () => import('../pages/reports/ChecklistCompletionReport.vue'));
const MaintenanceHistoryReport = lazy('MaintenanceHistoryReport', () => import('../pages/reports/MaintenanceHistoryReport.vue'));
const UsersReport = lazy('UsersReport', () => import('../pages/reports/UsersReport.vue'));
const LoginActivityReport = lazy('LoginActivityReport', () => import('../pages/reports/LoginActivityReport.vue'));
const ErrorLogsReport = lazy('ErrorLogsReport', () => import('../pages/reports/ErrorLogsReport.vue'));
const TopSellingProductsReport = lazy('TopSellingProductsReport', () => import('../pages/reports/TopSellingProductsReport.vue'));
const TopCustomersReport = lazy('TopCustomersReport', () => import('../pages/reports/TopCustomersReport.vue'));
const ExpensesReport = lazy('ExpensesReport', () => import('../pages/reports/ExpensesReport.vue'));
const DepositsReport = lazy('DepositsReport', () => import('../pages/reports/DepositsReport.vue'));
const SalesReport = lazy('SalesReport', () => import('../pages/reports/SalesReport.vue'));
const PurchasesReport = lazy('PurchasesReport', () => import('../pages/reports/PurchasesReport.vue'));
const QuantityAlertsReport = lazy('QuantityAlertsReport', () => import('../pages/reports/QuantityAlertsReport.vue'));
const StockReport = lazy('StockReport', () => import('../pages/reports/StockReport.vue'));
const ProductReport = lazy('ProductReport', () => import('../pages/reports/ProductReport.vue'));
// Drill-downs reached from a row in the corresponding list report.
const CustomerDetailReport = lazy('CustomerDetailReport', () => import('../pages/reports/CustomerDetailReport.vue'));
const SupplierDetailReport = lazy('SupplierDetailReport', () => import('../pages/reports/SupplierDetailReport.vue'));
const ProductDetailReport = lazy('ProductDetailReport', () => import('../pages/reports/ProductDetailReport.vue'));
const StockDetailReport = lazy('StockDetailReport', () => import('../pages/reports/StockDetailReport.vue'));
const UserDetailReport = lazy('UserDetailReport', () => import('../pages/reports/UserDetailReport.vue'));
const BatchHistoryReport = lazy('BatchHistoryReport', () => import('../pages/reports/BatchHistoryReport.vue'));
const ProductSalesReport = lazy('ProductSalesReport', () => import('../pages/reports/ProductSalesReport.vue'));
const ProductsSoldSummaryReport = lazy('ProductsSoldSummaryReport', () => import('../pages/reports/ProductsSoldSummaryReport.vue'));
const ProductPurchasesReport = lazy('ProductPurchasesReport', () => import('../pages/reports/ProductPurchasesReport.vue'));
const SellerReport = lazy('SellerReport', () => import('../pages/reports/SellerReport.vue'));
const TransactionsReport = lazy('TransactionsReport', () => import('../pages/reports/TransactionsReport.vue'));
const InternalLocationReport = lazy('InternalLocationReport', () => import('../pages/reports/InternalLocationReport.vue'));
// One component for sales-by-category and sales-by-brand; `meta.kind` selects.
const SalesByGroupReport = lazy('SalesByGroupReport', () => import('../pages/reports/SalesByGroupReport.vue'));
const ProfitAndLossReport = lazy('ProfitAndLossReport', () => import('../pages/reports/ProfitAndLossReport.vue'));
const ProfitReport = lazy('ProfitReport', () => import('../pages/reports/profit/ProfitReport.vue'));
const AnalyticsReport = lazy('AnalyticsReport', () => import('../pages/reports/AnalyticsReport.vue'));
const Sales = lazy('Sales', () => import('../pages/sales/Sales.vue'));
const PosSales = lazy('PosSales', () => import('../pages/pos/PosSales.vue'));
const SaleDetails = lazy('SaleDetails', () => import('../pages/sales/SaleDetails.vue'));
const SaleForm = lazy('SaleForm', () => import('../pages/sales/SaleForm.vue'));
const Purchases = lazy('Purchases', () => import('../pages/purchases/Purchases.vue'));
const PurchaseDetails = lazy('PurchaseDetails', () => import('../pages/purchases/PurchaseDetails.vue'));
const PurchaseForm = lazy('PurchaseForm', () => import('../pages/purchases/PurchaseForm.vue'));
const Quotations = lazy('Quotations', () => import('../pages/quotations/Quotations.vue'));
const QuotationDetails = lazy('QuotationDetails', () => import('../pages/quotations/QuotationDetails.vue'));
const QuotationForm = lazy('QuotationForm', () => import('../pages/quotations/QuotationForm.vue'));
const SaleReturns = lazy('SaleReturns', () => import('../pages/sale_return/SaleReturns.vue'));
const SaleReturnDetails = lazy('SaleReturnDetails', () => import('../pages/sale_return/SaleReturnDetails.vue'));
const SaleReturnForm = lazy('SaleReturnForm', () => import('../pages/sale_return/SaleReturnForm.vue'));
const PurchaseReturns = lazy('PurchaseReturns', () => import('../pages/purchase_return/PurchaseReturns.vue'));
const PurchaseReturnDetails = lazy('PurchaseReturnDetails', () => import('../pages/purchase_return/PurchaseReturnDetails.vue'));
const PurchaseReturnForm = lazy('PurchaseReturnForm', () => import('../pages/purchase_return/PurchaseReturnForm.vue'));
const Adjustments = lazy('Adjustments', () => import('../pages/adjustment/Adjustments.vue'));
const AdjustmentDetails = lazy('AdjustmentDetails', () => import('../pages/adjustment/AdjustmentDetails.vue'));
const AdjustmentForm = lazy('AdjustmentForm', () => import('../pages/adjustment/AdjustmentForm.vue'));
const Transfers = lazy('Transfers', () => import('../pages/transfers/Transfers.vue'));
const TransferDetails = lazy('TransferDetails', () => import('../pages/transfers/TransferDetails.vue'));
const TransferForm = lazy('TransferForm', () => import('../pages/transfers/TransferForm.vue'));
const Products = lazy('Products', () => import('../pages/products/Products.vue'));
const ProductDetails = lazy('ProductDetails', () => import('../pages/products/ProductDetails.vue'));
const CountStock = lazy('CountStock', () => import('../pages/products/CountStock.vue'));
const Batches = lazy('Batches', () => import('../pages/products/Batches.vue'));
const ProductForm = lazy('ProductForm', () => import('../pages/products/ProductForm.vue'));
const ImportProducts = lazy('ImportProducts', () => import('../pages/products/ImportProducts.vue'));
const ImportProductsUpdate = lazy('ImportProductsUpdate', () => import('../pages/products/ImportProductsUpdate.vue'));
const OpeningStockImport = lazy('OpeningStockImport', () => import('../pages/products/OpeningStockImport.vue'));
const Barcode = lazy('Barcode', () => import('../pages/products/Barcode.vue'));
const Accounts = lazy('Accounts', () => import('../pages/accounting/Accounts.vue'));
const TransferMoney = lazy('TransferMoney', () => import('../pages/accounting/TransferMoney.vue'));
const Expenses = lazy('Expenses', () => import('../pages/expenses/Expenses.vue'));
const ExpenseForm = lazy('ExpenseForm', () => import('../pages/expenses/ExpenseForm.vue'));
const ExpenseCategories = lazy('ExpenseCategories', () => import('../pages/expenses/ExpenseCategories.vue'));
const Damages = lazy('Damages', () => import('../pages/damages/Damages.vue'));
const DamageForm = lazy('DamageForm', () => import('../pages/damages/DamageForm.vue'));
const Shipments = lazy('Shipments', () => import('../pages/sales/Shipments.vue'));
const CustomersWithoutLogin = lazy('CustomersWithoutLogin', () => import('../pages/people/CustomersWithoutLogin.vue'));
const CustomersWithLogin = lazy('CustomersWithLogin', () => import('../pages/people/CustomersWithLogin.vue'));
const LoyaltyRewards = lazy('LoyaltyRewards', () => import('../pages/loyalty/LoyaltyRewards.vue'));
const RealTimeSalesCounter = lazy('RealTimeSalesCounter', () => import('../pages/RealTimeSalesCounter.vue'));
const CustomerDisplaySetup = lazy('CustomerDisplaySetup', () => import('../pages/CustomerDisplaySetup.vue'));
const ModuleSettings = lazy('ModuleSettings', () => import('../pages/settings/ModuleSettings.vue'));
const Modules = lazy('Modules', () => import('../pages/settings/Modules.vue'));
const UpdateSettings = lazy('UpdateSettings', () => import('../pages/settings/UpdateSettings.vue'));
const SystemSettings = lazy('SystemSettings', () => import('../pages/settings/SystemSettings.vue'));
const QuickBooksSync = lazy('QuickBooksSync', () => import('../pages/settings/QuickBooksSync.vue'));
const ZatcaSettings = lazy('ZatcaSettings', () => import('../pages/settings/ZatcaSettings.vue'));
const WooCommerceSettings = lazy('WooCommerceSettings', () => import('../pages/settings/WooCommerceSettings.vue'));
// Integrations platform
const IntegrationsHub = lazy('IntegrationsHub', () => import('../pages/integrations/IntegrationsHub.vue'));
const SlackSettings = lazy('SlackSettings', () => import('../pages/integrations/SlackSettings.vue'));
const TelegramSettings = lazy('TelegramSettings', () => import('../pages/integrations/TelegramSettings.vue'));
const SallaSettings = lazy('SallaSettings', () => import('../pages/integrations/SallaSettings.vue'));
const XeroSettings = lazy('XeroSettings', () => import('../pages/integrations/XeroSettings.vue'));
const PrestashopSettings = lazy('PrestashopSettings', () => import('../pages/integrations/PrestashopSettings.vue'));
const GoogleSheetsSettings = lazy('GoogleSheetsSettings', () => import('../pages/integrations/GoogleSheetsSettings.vue'));
const MailchimpSettings = lazy('MailchimpSettings', () => import('../pages/integrations/MailchimpSettings.vue'));
const JumiaSettings = lazy('JumiaSettings', () => import('../pages/integrations/JumiaSettings.vue'));
const DueAssets = lazy('DueAssets', () => import('../pages/assets/DueAssets.vue'));
const Subscriptions = lazy('Subscriptions', () => import('../pages/subscriptions/Subscriptions.vue'));
const SubscriptionForm = lazy('SubscriptionForm', () => import('../pages/subscriptions/SubscriptionForm.vue'));
const SubscriptionDetails = lazy('SubscriptionDetails', () => import('../pages/subscriptions/SubscriptionDetails.vue'));
const BookingCalendar = lazy('BookingCalendar', () => import('../pages/bookings/BookingCalendar.vue'));
const GroupPermissions = lazy('GroupPermissions', () => import('../pages/permissions/GroupPermissions.vue'));
const PermissionForm = lazy('PermissionForm', () => import('../pages/permissions/PermissionForm.vue'));
const StoreSettings = lazy('StoreSettings', () => import('../pages/store/StoreSettings.vue'));
const StorePaymentGateway = lazy('StorePaymentGateway', () => import('../pages/store/StorePaymentGateway.vue'));
const StoreOrders = lazy('StoreOrders', () => import('../pages/store/Orders.vue'));
const StoreOrderShow = lazy('StoreOrderShow', () => import('../pages/store/OrderShow.vue'));
const StoreCollections = lazy('StoreCollections', () => import('../pages/store/Collections.vue'));
const StoreCollectionForm = lazy('StoreCollectionForm', () => import('../pages/store/CollectionForm.vue'));
const StoreMessages = lazy('StoreMessages', () => import('../pages/store/Messages.vue'));
const StoreInviteCodes = lazy('StoreInviteCodes', () => import('../pages/store/InviteCodes.vue'));
const StoreFlashSales = lazy('StoreFlashSales', () => import('../pages/store/FlashSales.vue'));
const StoreSubscribers = lazy('StoreSubscribers', () => import('../pages/store/Subscribers.vue'));
const StoreQuoteRequests = lazy('StoreQuoteRequests', () => import('../pages/store/QuoteRequests.vue'));
const StoreReviews = lazy('StoreReviews', () => import('../pages/store/Reviews.vue'));
const StoreReturns = lazy('StoreReturns', () => import('../pages/store/Returns.vue'));
const StoreCoupons = lazy('StoreCoupons', () => import('../pages/store/Coupons.vue'));
const StoreTaxRates = lazy('StoreTaxRates', () => import('../pages/store/TaxRates.vue'));
const StorePendingCustomers = lazy('StorePendingCustomers', () => import('../pages/store/PendingCustomers.vue'));
const StorePopups = lazy('StorePopups', () => import('../pages/store/Popups.vue'));
const StoreShippingMethods = lazy('StoreShippingMethods', () => import('../pages/store/ShippingMethods.vue'));
const StoreShippingZones = lazy('StoreShippingZones', () => import('../pages/store/ShippingZones.vue'));
const StoreBanners = lazy('StoreBanners', () => import('../pages/store/Banners.vue'));
const EmailOfficeSettings = lazy('EmailOfficeSettings', () => import('../pages/email-office/EmailOfficeSettings.vue'));
const EmailOfficeList = lazy('EmailOfficeList', () => import('../pages/email-office/EmailOfficeList.vue'));
const HelpdeskDashboard = lazy('HelpdeskDashboard', () => import('../pages/helpdesk/HelpdeskDashboard.vue'));
const HelpdeskTickets = lazy('HelpdeskTickets', () => import('../pages/helpdesk/HelpdeskTickets.vue'));
const HelpdeskTicket = lazy('HelpdeskTicket', () => import('../pages/helpdesk/HelpdeskTicket.vue'));
const HelpdeskSettings = lazy('HelpdeskSettings', () => import('../pages/helpdesk/HelpdeskSettings.vue'));
const HelpdeskMyTickets = lazy('HelpdeskMyTickets', () => import('../pages/helpdesk/MyTickets.vue'));
const StoreGallery = lazy('StoreGallery', () => import('../pages/store/Gallery.vue'));
const IntranetHome = lazy('IntranetHome', () => import('../pages/intranet/Home.vue'));
const IntranetNewsList = lazy('IntranetNewsList', () => import('../pages/intranet/NewsList.vue'));
const IntranetNewsShow = lazy('IntranetNewsShow', () => import('../pages/intranet/NewsShow.vue'));
const IntranetPageShow = lazy('IntranetPageShow', () => import('../pages/intranet/PageShow.vue'));
const IntranetFiles = lazy('IntranetFiles', () => import('../pages/intranet/Files.vue'));
const IntranetGallery = lazy('IntranetGallery', () => import('../pages/intranet/Gallery.vue'));
const IntranetAlbumShow = lazy('IntranetAlbumShow', () => import('../pages/intranet/AlbumShow.vue'));
const IntranetCalendar = lazy('IntranetCalendar', () => import('../pages/intranet/Calendar.vue'));
const IntranetAdminNews = lazy('IntranetAdminNews', () => import('../pages/intranet/AdminNews.vue'));
const IntranetAdminFiles = lazy('IntranetAdminFiles', () => import('../pages/intranet/AdminFiles.vue'));
const IntranetAdminGallery = lazy('IntranetAdminGallery', () => import('../pages/intranet/AdminGallery.vue'));
const IntranetAdminEvents = lazy('IntranetAdminEvents', () => import('../pages/intranet/AdminEvents.vue'));
const IntranetAdminPages = lazy('IntranetAdminPages', () => import('../pages/intranet/AdminPages.vue'));
const StoreBannerForm = lazy('StoreBannerForm', () => import('../pages/store/BannerForm.vue'));
const Properties = lazy('Properties', () => import('../pages/realestate/Properties.vue'));
const PropertyForm = lazy('PropertyForm', () => import('../pages/realestate/PropertyForm.vue'));
const PropertyCategories = lazy('PropertyCategories', () => import('../pages/realestate/PropertyCategories.vue'));
const PropertyInquiries = lazy('PropertyInquiries', () => import('../pages/realestate/PropertyInquiries.vue'));
const AiReports = lazy('AiReports', () => import('../pages/reports/AiReports.vue'));
const Sales3DDashboard = lazy('Sales3DDashboard', () => import('../pages/dashboard/Sales3DDashboard.vue'));
const AccountingDashboard = lazy('AccountingDashboard', () => import('../pages/accounting/v2/AccountingDashboard.vue'));
const ChartOfAccounts = lazy('ChartOfAccounts', () => import('../pages/accounting/v2/ChartOfAccounts.vue'));
const JournalEntries = lazy('JournalEntries', () => import('../pages/accounting/v2/JournalEntries.vue'));
const TrialBalance = lazy('TrialBalance', () => import('../pages/accounting/v2/TrialBalance.vue'));
const ProfitAndLossV2 = lazy('ProfitAndLossV2', () => import('../pages/accounting/v2/ProfitAndLoss.vue'));
const BalanceSheet = lazy('BalanceSheet', () => import('../pages/accounting/v2/BalanceSheet.vue'));
const TaxReportV2 = lazy('TaxReportV2', () => import('../pages/accounting/v2/TaxReport.vue'));
const MeetingDashboard = lazy('MeetingDashboard', () => import('../pages/meeting/MeetingDashboard.vue'));
const MeetingDetails = lazy('MeetingDetails', () => import('../pages/meeting/MeetingDetails.vue'));
const MeetingCalendar = lazy('MeetingCalendar', () => import('../pages/meeting/MeetingCalendar.vue'));
const MeetingReports = lazy('MeetingReports', () => import('../pages/meeting/MeetingReports.vue'));
const WalletDashboard = lazy('WalletDashboard', () => import('../pages/ewallet/WalletDashboard.vue'));
const WalletItems = lazy('WalletItems', () => import('../pages/ewallet/WalletItems.vue'));
const WalletSettings = lazy('WalletSettings', () => import('../pages/ewallet/WalletSettings.vue'));
const RecruitDashboard = lazy('RecruitDashboard', () => import('../pages/recruit/RecruitDashboard.vue'));
const RecruitJobs = lazy('RecruitJobs', () => import('../pages/recruit/RecruitJobs.vue'));
const RecruitCategories = lazy('RecruitCategories', () => import('../pages/recruit/RecruitCategories.vue'));
const RecruitCandidates = lazy('RecruitCandidates', () => import('../pages/recruit/RecruitCandidates.vue'));
const RecruitApplications = lazy('RecruitApplications', () => import('../pages/recruit/RecruitApplications.vue'));
const RecruitInterviews = lazy('RecruitInterviews', () => import('../pages/recruit/RecruitInterviews.vue'));
const RecruitReports = lazy('RecruitReports', () => import('../pages/recruit/RecruitReports.vue'));
const CommissionPrograms = lazy('CommissionPrograms', () => import('../pages/commissions/CommissionPrograms.vue'));
const SalesAgents = lazy('SalesAgents', () => import('../pages/commissions/SalesAgents.vue'));
const CommissionRules = lazy('CommissionRules', () => import('../pages/commissions/CommissionRules.vue'));
const CommissionReceipts = lazy('CommissionReceipts', () => import('../pages/commissions/CommissionReceipts.vue'));
const CommissionReport = lazy('CommissionReport', () => import('../pages/commissions/CommissionReport.vue'));
const ServiceJobsList = lazy('ServiceJobsList', () => import('../pages/service/ServiceJobsList.vue'));
const ServiceJobForm = lazy('ServiceJobForm', () => import('../pages/service/ServiceJobForm.vue'));
const ServiceJobDetails = lazy('ServiceJobDetails', () => import('../pages/service/ServiceJobDetails.vue'));
const ServiceTechnicians = lazy('ServiceTechnicians', () => import('../pages/service/ServiceTechnicians.vue'));
const ServiceChecklistCategories = lazy('ServiceChecklistCategories', () => import('../pages/service/ServiceChecklistCategories.vue'));
const ServiceChecklists = lazy('ServiceChecklists', () => import('../pages/service/ServiceChecklists.vue'));
const CustomerMaintenanceHistory = lazy('CustomerMaintenanceHistory', () => import('../pages/service/CustomerMaintenanceHistory.vue'));
const ImportCustomers = lazy('ImportCustomers', () => import('../pages/people/ImportCustomers.vue'));
const ImportSuppliers = lazy('ImportSuppliers', () => import('../pages/people/ImportSuppliers.vue'));
const ImportPurchases = lazy('ImportPurchases', () => import('../pages/purchases/ImportPurchases.vue'));
const ImportSales = lazy('ImportSales', () => import('../pages/sales/ImportSales.vue'));
const PaymentMethods = lazy('PaymentMethods', () => import('../pages/settings/PaymentMethods.vue'));
const PaymentGateway = lazy('PaymentGateway', () => import('../pages/settings/PaymentGateway.vue'));
const MailSettings = lazy('MailSettings', () => import('../pages/settings/MailSettings.vue'));
const LoginDevices = lazy('LoginDevices', () => import('../pages/settings/LoginDevices.vue'));
const SystemHealth = lazy('SystemHealth', () => import('../pages/settings/SystemHealth.vue'));
const SmsTemplates = lazy('SmsTemplates', () => import('../pages/settings/SmsTemplates.vue'));
const EmailTemplates = lazy('EmailTemplates', () => import('../pages/settings/EmailTemplates.vue'));
const CustomFields = lazy('CustomFields', () => import('../pages/settings/CustomFields.vue'));
const Backup = lazy('Backup', () => import('../pages/settings/Backup.vue'));
const PosSettings = lazy('PosSettings', () => import('../pages/settings/PosSettings.vue'));
const LoginPageSettings = lazy('LoginPageSettings', () => import('../pages/settings/LoginPageSettings.vue'));
const PwaSettings = lazy('PwaSettings', () => import('../pages/settings/PwaSettings.vue'));
const SmsSettings = lazy('SmsSettings', () => import('../pages/settings/SmsSettings.vue'));
const Languages = lazy('Languages', () => import('../pages/settings/Languages.vue'));
const TranslationsView = lazy('TranslationsView', () => import('../pages/settings/TranslationsView.vue'));
const Webhooks = lazy('Webhooks', () => import('../pages/settings/Webhooks.vue'));
const SidebarMenuManager = lazy('SidebarMenuManager', () => import('../pages/settings/SidebarMenuManager.vue'));
const SerialNumbers = lazy('SerialNumbers', () => import('../pages/serial_numbers/SerialNumbers.vue'));
const SerialNumberDetails = lazy('SerialNumberDetails', () => import('../pages/serial_numbers/SerialNumberDetails.vue'));
const Deposits = lazy('Deposits', () => import('../pages/deposits/Deposits.vue'));
const DepositForm = lazy('DepositForm', () => import('../pages/deposits/DepositForm.vue'));
const DepositCategories = lazy('DepositCategories', () => import('../pages/deposits/DepositCategories.vue'));
const CashFlowReport = lazy('CashFlowReport', () => import('../pages/reports/CashFlowReport.vue'));
const StockTransferReport = lazy('StockTransferReport', () => import('../pages/reports/StockTransferReport.vue'));
const ReturnRatioReport = lazy('ReturnRatioReport', () => import('../pages/reports/ReturnRatioReport.vue'));
const StockAgingReport = lazy('StockAgingReport', () => import('../pages/reports/StockAgingReport.vue'));
const InventoryValuationSummaryReport = lazy('InventoryValuationSummaryReport', () => import('../pages/reports/InventoryValuationSummaryReport.vue'));
const StockInventoryValuationReport = lazy('StockInventoryValuationReport', () => import('../pages/reports/StockInventoryValuationReport.vue'));
const WarehouseReport = lazy('WarehouseReport', () => import('../pages/reports/WarehouseReport.vue'));
// --- People (Wave C) ---
const Customers = lazy('Customers', () => import('../pages/people/Customers.vue'));
const CustomerForm = lazy('CustomerForm', () => import('../pages/people/CustomerForm.vue'));
const Suppliers = lazy('Suppliers', () => import('../pages/people/Suppliers.vue'));
const SupplierForm = lazy('SupplierForm', () => import('../pages/people/SupplierForm.vue'));
const SupplierDetails = lazy('SupplierDetails', () => import('../pages/people/SupplierDetails.vue'));
const Users = lazy('Users', () => import('../pages/people/Users.vue'));
const UserForm = lazy('UserForm', () => import('../pages/people/UserForm.vue'));
// --- HRM (Wave C) ---
const Companies = lazy('Companies', () => import('../pages/hrm/Companies.vue'));
const Departments = lazy('Departments', () => import('../pages/hrm/Departments.vue'));
const Designations = lazy('Designations', () => import('../pages/hrm/Designations.vue'));
const Holidays = lazy('Holidays', () => import('../pages/hrm/Holidays.vue'));
const OfficeShifts = lazy('OfficeShifts', () => import('../pages/hrm/OfficeShifts.vue'));
// --- Assets (Wave C) ---
const Assets = lazy('Assets', () => import('../pages/assets/Assets.vue'));
const AssetForm = lazy('AssetForm', () => import('../pages/assets/AssetForm.vue'));
const AssetCategories = lazy('AssetCategories', () => import('../pages/assets/AssetCategories.vue'));
const AssetsDashboard = lazy('AssetsDashboard', () => import('../pages/assets/AssetsDashboard.vue'));
const AssetDetails = lazy('AssetDetails', () => import('../pages/assets/AssetDetails.vue'));
const AssetAssignments = lazy('AssetAssignments', () => import('../pages/assets/AssetAssignments.vue'));
const AssetMaintenance = lazy('AssetMaintenance', () => import('../pages/assets/AssetMaintenance.vue'));
const AssetTransfers = lazy('AssetTransfers', () => import('../pages/assets/AssetTransfers.vue'));
const AssetDepreciation = lazy('AssetDepreciation', () => import('../pages/assets/AssetDepreciation.vue'));
const AssetReports = lazy('AssetReports', () => import('../pages/assets/AssetReports.vue'));

// --- Shopify Integration ---
const ShopifyDashboard = lazy('ShopifyDashboard', () => import('../pages/shopify/ShopifyDashboard.vue'));
const ShopifyStores = lazy('ShopifyStores', () => import('../pages/shopify/ShopifyStores.vue'));
const ShopifyStoreDetails = lazy('ShopifyStoreDetails', () => import('../pages/shopify/ShopifyStoreDetails.vue'));
const ShopifySyncCenter = lazy('ShopifySyncCenter', () => import('../pages/shopify/ShopifySyncCenter.vue'));
const ShopifyMappings = lazy('ShopifyMappings', () => import('../pages/shopify/ShopifyMappings.vue'));
const ShopifyLogs = lazy('ShopifyLogs', () => import('../pages/shopify/ShopifyLogs.vue'));

// --- Advanced Manufacturing MRP ---
const MrpDashboard = lazy('MrpDashboard', () => import('../pages/manufacturing/MrpDashboard.vue'));
const MrpProductionOrders = lazy('MrpProductionOrders', () => import('../pages/manufacturing/ProductionOrders.vue'));
const MrpProductionOrderForm = lazy('MrpProductionOrderForm', () => import('../pages/manufacturing/ProductionOrderForm.vue'));
const MrpProductionOrderDetails = lazy('MrpProductionOrderDetails', () => import('../pages/manufacturing/ProductionOrderDetails.vue'));
const MrpWorkOrders = lazy('MrpWorkOrders', () => import('../pages/manufacturing/WorkOrders.vue'));
const MrpBoms = lazy('MrpBoms', () => import('../pages/manufacturing/Boms.vue'));
const MrpBomForm = lazy('MrpBomForm', () => import('../pages/manufacturing/BomForm.vue'));
const MrpWorkCenters = lazy('MrpWorkCenters', () => import('../pages/manufacturing/WorkCenters.vue'));
const MrpQualityChecks = lazy('MrpQualityChecks', () => import('../pages/manufacturing/QualityChecks.vue'));
const MrpPlanning = lazy('MrpPlanning', () => import('../pages/manufacturing/MrpPlanning.vue'));
const MrpReports = lazy('MrpReports', () => import('../pages/manufacturing/MrpReports.vue'));
// --- Bookings (Wave C) ---
const Bookings = lazy('Bookings', () => import('../pages/bookings/Bookings.vue'));
const BookingForm = lazy('BookingForm', () => import('../pages/bookings/BookingForm.vue'));
const OnlineBooking = lazy('OnlineBooking', () => import('../pages/bookings/OnlineBooking.vue'));
const KitchenDisplay = lazy('KitchenDisplay', () => import('../pages/kitchen/KitchenDisplay.vue'));
const KitchenReport = lazy('KitchenReport', () => import('../pages/kitchen/KitchenReport.vue'));
const Trays = lazy('Trays', () => import('../pages/bookings/Trays.vue'));
const Meetings = lazy('Meetings', () => import('../pages/meeting/Meetings.vue'));
// --- Knowledge base (Wave C) ---
const KnowledgeBase = lazy('KnowledgeBase', () => import('../pages/knowledge_base/KnowledgeBase.vue'));
const KnowledgeBaseGroups = lazy('KnowledgeBaseGroups', () => import('../pages/knowledge_base/KnowledgeBaseGroups.vue'));
const KnowledgeBaseArticle = lazy('KnowledgeBaseArticle', () => import('../pages/knowledge_base/KnowledgeBaseArticle.vue'));
const KnowledgeBaseArticleForm = lazy('KnowledgeBaseArticleForm', () => import('../pages/knowledge_base/KnowledgeBaseArticleForm.vue'));
const Profile = lazy('Profile', () => import('../pages/profile/Profile.vue'));
const CustomerDetails = lazy('CustomerDetails', () => import('../pages/people/CustomerDetails.vue'));
// --- Projects (Wave C) ---
const Projects = lazy('Projects', () => import('../pages/projects/Projects.vue'));
const ProjectForm = lazy('ProjectForm', () => import('../pages/projects/ProjectForm.vue'));
const Tasks = lazy('Tasks', () => import('../pages/tasks/Tasks.vue'));
const TaskForm = lazy('TaskForm', () => import('../pages/tasks/TaskForm.vue'));
const ProjectsDashboard = lazy('ProjectsDashboard', () => import('../pages/projects/ProjectsDashboard.vue'));
const TaskBoard = lazy('TaskBoard', () => import('../pages/projects/TaskBoard.vue'));
const ProjectMilestones = lazy('ProjectMilestones', () => import('../pages/projects/Milestones.vue'));
const ProjectTimesheets = lazy('ProjectTimesheets', () => import('../pages/projects/Timesheets.vue'));
const ProjectReports = lazy('ProjectReports', () => import('../pages/projects/ProjectReports.vue'));
const ProjectDetail = lazy('ProjectDetail', () => import('../pages/projects/ProjectDetail.vue'));
const MyProjects = lazy('MyProjects', () => import('../pages/projects/MyProjects.vue'));
const Promotions = lazy('Promotions', () => import('../pages/promotions/Promotions.vue'));
const PromotionForm = lazy('PromotionForm', () => import('../pages/promotions/PromotionForm.vue'));
const PromotionUsages = lazy('PromotionUsages', () => import('../pages/promotions/PromotionUsages.vue'));
// HRM -> Contratos de empleados = the RRHH contracts (employee_contracts, 2026-12-07); the old screens of the empty "contracts" table are retired.
const HrContractsList = lazy('HrContractsList', () => import('../pages/hrm/HrContractsList.vue'));
const HrContractTemplates = lazy('HrContractTemplates', () => import('../pages/hrm/HrContractTemplates.vue'));
const SalesContracts = lazy('SalesContracts', () => import('../pages/sales_contracts/SalesContracts.vue'));
const SalesContractForm = lazy('SalesContractForm', () => import('../pages/sales_contracts/SalesContractForm.vue'));
const SalesContractView = lazy('SalesContractView', () => import('../pages/sales_contracts/SalesContractView.vue'));
const DocumentArchive = lazy('DocumentArchive', () => import('../pages/documents/DocumentArchive.vue'));
const FleetDashboard = lazy('FleetDashboard', () => import('../pages/fleet/FleetDashboard.vue'));
const Vehicles = lazy('Vehicles', () => import('../pages/fleet/Vehicles.vue'));
const VehicleForm = lazy('VehicleForm', () => import('../pages/fleet/VehicleForm.vue'));
const VehicleDetails = lazy('VehicleDetails', () => import('../pages/fleet/VehicleDetails.vue'));
const FleetMaintenance = lazy('FleetMaintenance', () => import('../pages/fleet/Maintenance.vue'));
const FleetFuelLogs = lazy('FleetFuelLogs', () => import('../pages/fleet/FuelLogs.vue'));
const FleetAssignments = lazy('FleetAssignments', () => import('../pages/fleet/Assignments.vue'));
const FleetReports = lazy('FleetReports', () => import('../pages/fleet/FleetReports.vue'));
const HospitalDashboard = lazy('HospitalDashboard', () => import('../pages/hospital/HospitalDashboard.vue'));
const HospitalPatients = lazy('HospitalPatients', () => import('../pages/hospital/Patients.vue'));
const PatientForm = lazy('PatientForm', () => import('../pages/hospital/PatientForm.vue'));
const PatientDetails = lazy('PatientDetails', () => import('../pages/hospital/PatientDetails.vue'));
const HospitalDoctors = lazy('HospitalDoctors', () => import('../pages/hospital/Doctors.vue'));
const HospitalDepartments = lazy('HospitalDepartments', () => import('../pages/hospital/HospitalDepartments.vue'));
const HospitalAppointments = lazy('HospitalAppointments', () => import('../pages/hospital/Appointments.vue'));
const HospitalVisits = lazy('HospitalVisits', () => import('../pages/hospital/Visits.vue'));
const HospitalVisitForm = lazy('HospitalVisitForm', () => import('../pages/hospital/VisitForm.vue'));
const HospitalWards = lazy('HospitalWards', () => import('../pages/hospital/Wards.vue'));
const HospitalAdmissions = lazy('HospitalAdmissions', () => import('../pages/hospital/Admissions.vue'));
const HospitalLabTests = lazy('HospitalLabTests', () => import('../pages/hospital/LabTests.vue'));
const HospitalLabOrders = lazy('HospitalLabOrders', () => import('../pages/hospital/LabOrders.vue'));
const HospitalInvoices = lazy('HospitalInvoices', () => import('../pages/hospital/Invoices.vue'));
const HospitalReports = lazy('HospitalReports', () => import('../pages/hospital/HospitalReports.vue'));
const HospitalEr = lazy('HospitalEr', () => import('../pages/hospital/EmergencyRoom.vue'));
const HospitalPharmacy = lazy('HospitalPharmacy', () => import('../pages/hospital/Pharmacy.vue'));
const ClinicAgenda = lazy('ClinicAgenda', () => import('../pages/hospital/ClinicAgenda.vue'));
const NursingStation = lazy('NursingStation', () => import('../pages/hospital/NursingStation.vue'));
const SpecialistConsult = lazy('SpecialistConsult', () => import('../pages/hospital/SpecialistConsult.vue'));
const ClinicReports = lazy('ClinicReports', () => import('../pages/hospital/ClinicReports.vue'));
const HospitalDesk = lazy('HospitalDesk', () => import('../pages/hospital/AdmissionDesk.vue'));
const HospitalMyPatients = lazy('HospitalMyPatients', () => import('../pages/hospital/MyPatients.vue'));
const HospitalTreatments = lazy('HospitalTreatments', () => import('../pages/hospital/Treatments.vue'));
const HospitalSurgery = lazy('HospitalSurgery', () => import('../pages/hospital/Surgery.vue'));
const HospitalShifts = lazy('HospitalShifts', () => import('../pages/hospital/StaffShifts.vue'));
const HospitalSetup = lazy('HospitalSetup', () => import('../pages/hospital/HospitalSetup.vue'));
const HospitalHome = lazy('HospitalHome', () => import('../pages/hospital/HospitalHome.vue'));
const HospitalTower = lazy('HospitalTower', () => import('../pages/hospital/ControlTower.vue'));
const HospitalRounds = lazy('HospitalRounds', () => import('../pages/hospital/Rounds.vue'));
const HospitalTriage = lazy('HospitalTriage', () => import('../pages/hospital/Triage.vue'));
const SchoolDashboard = lazy('SchoolDashboard', () => import('../pages/school/SchoolDashboard.vue'));
const SchoolStudents = lazy('SchoolStudents', () => import('../pages/school/Students.vue'));
const SchoolStudentForm = lazy('SchoolStudentForm', () => import('../pages/school/StudentForm.vue'));
const SchoolStudentDetails = lazy('SchoolStudentDetails', () => import('../pages/school/StudentDetails.vue'));
const SchoolTeachers = lazy('SchoolTeachers', () => import('../pages/school/Teachers.vue'));
const SchoolAcademics = lazy('SchoolAcademics', () => import('../pages/school/Academics.vue'));
const SchoolEnrollments = lazy('SchoolEnrollments', () => import('../pages/school/Enrollments.vue'));
const SchoolAttendance = lazy('SchoolAttendance', () => import('../pages/school/Attendance.vue'));
const SchoolTimetable = lazy('SchoolTimetable', () => import('../pages/school/Timetable.vue'));
const SchoolExams = lazy('SchoolExams', () => import('../pages/school/Exams.vue'));
const SchoolFees = lazy('SchoolFees', () => import('../pages/school/Fees.vue'));
const SchoolReports = lazy('SchoolReports', () => import('../pages/school/SchoolReports.vue'));
const Employees = lazy('Employees', () => import('../pages/hrm/Employees.vue'));
const EmployeeForm = lazy('EmployeeForm', () => import('../pages/hrm/EmployeeForm.vue'));
const PortfolioAdmin = lazy('PortfolioAdmin', () => import('../pages/portfolio/PortfolioAdmin.vue'));
const PortfolioSettings = lazy('PortfolioSettings', () => import('../pages/portfolio/PortfolioSettings.vue'));
// Portfolio tablet catalogs (2026-10-25): menu / models.
const CatalogsList = lazy('CatalogsList', () => import('../pages/portfolio/CatalogsList.vue'));
const CatalogEditor = lazy('CatalogEditor', () => import('../pages/portfolio/CatalogEditor.vue'));
// Forms module (2026-10-24): forms embedded on websites / the store.
const FormsList = lazy('FormsList', () => import('../pages/forms/FormsList.vue'));
const FormsDashboard = lazy('FormsDashboard', () => import('../pages/forms/FormsDashboard.vue'));
const FormsReport = lazy('FormsReport', () => import('../pages/forms/FormsReport.vue'));
const FormBuilder = lazy('FormBuilder', () => import('../pages/forms/FormBuilder.vue'));
const FormSubmissions = lazy('FormSubmissions', () => import('../pages/forms/FormSubmissions.vue'));
const EmployeeDetails = lazy('EmployeeDetails', () => import('../pages/hrm/EmployeeDetails.vue'));
const Attendance = lazy('Attendance', () => import('../pages/hrm/Attendance.vue'));
const AttendanceSheet = lazy('AttendanceSheet', () => import('../pages/hrm/AttendanceSheet.vue'));
const AbsenceCalendar = lazy('AbsenceCalendar', () => import('../pages/hrm/AbsenceCalendar.vue'));
const Leaves = lazy('Leaves', () => import('../pages/hrm/Leaves.vue'));
const LeaveTypes = lazy('LeaveTypes', () => import('../pages/hrm/LeaveTypes.vue'));
const Payrolls = lazy('Payrolls', () => import('../pages/hrm/Payrolls.vue'));
const MarketingDashboard = lazy('MarketingDashboard', () => import('../pages/marketing/MarketingDashboard.vue'));
const Campaigns = lazy('Campaigns', () => import('../pages/marketing/Campaigns.vue'));
const CampaignForm = lazy('CampaignForm', () => import('../pages/marketing/CampaignForm.vue'));
const CampaignDetails = lazy('CampaignDetails', () => import('../pages/marketing/CampaignDetails.vue'));
const Segments = lazy('Segments', () => import('../pages/marketing/Segments.vue'));
const MarketingTemplates = lazy('MarketingTemplates', () => import('../pages/marketing/Templates.vue'));
const MarketingReports = lazy('MarketingReports', () => import('../pages/marketing/MarketingReports.vue'));
const MarketingSettings = lazy('MarketingSettings', () => import('../pages/marketing/MarketingSettings.vue'));

// `permission` values come from the legacy sidebar's own gates (config/menu.js).
const routes = [
    // Diagnostic page — outside AdminLayout, no auth, no data, no charts.
    { path: '/ping', name: 'ping', component: Ping, meta: { skipAuth: true, title: 'Ping' } },
    // POS 1:1 port — fullscreen, outside AdminLayout. Deliberately absent
    // from the sidebar until the parity pass signs off (legacy stays live).
    { path: '/pos', name: 'pos', component: PosPage, meta: { title: 'POS', permission: 'Pos_view' } },
    {
        path: '/',
        component: AdminLayout,
        children: [
            { path: '', redirect: '/dashboard' },
            { path: 'dashboard', name: 'dashboard', component: Dashboard, meta: { title: 'Dashboard', permission: 'dashboard' } },
            // Each user's own home shortcut buttons + what opens after sign-in (no permission: own account).
            { path: 'home-buttons', name: 'home-buttons', component: HomeButtons, meta: { title: 'Home Buttons', permission: 'dashboard' } },
            { path: 'brands', name: 'brands', component: Brands, meta: { title: 'Brands', permission: 'brand' } },
            { path: 'categories', name: 'categories', component: Categories, meta: { title: 'Categories', permission: 'category' } },
            { path: 'subcategories', name: 'subcategories', component: SubCategories, meta: { title: 'SubCategories', permission: 'subcategory' } },
            { path: 'units', name: 'units', component: Units, meta: { title: 'Units', permission: 'unit' } },
            { path: 'size-guides', name: 'size-guides', component: SizeGuides, meta: { title: 'Size Guides', permission: 'size_guides' } },
            { path: 'currencies', name: 'currencies', component: Currencies, meta: { title: 'Currencies', permission: 'currency', systemOnly: true } },
            { path: 'warehouses', name: 'warehouses', component: Warehouses, meta: { title: 'Locations', permission: 'warehouse' } },
            // Reports
            { path: 'reports/dead-stock', name: 'dead-stock-report', component: DeadStockReport, meta: { title: 'Dead Stock Report', permission: 'Dead_Stock_Report' } },
            { path: 'reports/zero-sales', name: 'zero-sales-report', component: ZeroSalesReport, meta: { title: 'Zero Sales Products & Services', permission: 'zeroSalesProducts' } },
            { path: 'reports/negative-stock', name: 'negative-stock-report', component: NegativeStockReport, meta: { title: 'Negative Stock', permission: 'negative_stock_report' } },
            { path: 'reports/expiry', name: 'expiry-report', component: ExpiryReport, meta: { title: 'Expiry Report', permission: 'expiry_report' } },
            { path: 'reports/discount-summary', name: 'discount-summary-report', component: DiscountSummaryReport, meta: { title: 'Discount Summary', permission: 'discount_summary_report' } },
            { path: 'reports/tax-summary', name: 'tax-summary-report', component: TaxSummaryReport, meta: { title: 'Tax Summary', permission: 'tax_summary_report' } },
            { path: 'reports/loyalty-points', name: 'loyalty-points-report', component: LoyaltyPointsReport, meta: { title: 'Loyalty Points', permission: 'customer_loyalty_points_report', requiresSetting: 'customerLoyaltyEnabled' } },
            { path: 'reports/inactive-customers', name: 'inactive-customers-report', component: InactiveCustomersReport, meta: { title: 'Inactive Customers', permission: 'inactive_customers_report' } },
            { path: 'reports/draft-invoices', name: 'draft-invoices-report', component: DraftInvoicesReport, meta: { title: 'Draft Invoices', permission: 'draft_invoices_report' } },
            { path: 'reports/top-suppliers', name: 'top-suppliers-report', component: TopSuppliersReport, meta: { title: 'Top Suppliers', permission: 'Top_Suppliers_Report' } },
            { path: 'reports/warranty', name: 'warranty-report', component: WarrantyReport, meta: { title: 'Warranty & Guarantee', permission: 'report_warranty' } },
            { path: 'reports/stock-adjustment', name: 'stock-adjustment-report', component: StockAdjustmentReport, meta: { title: 'Stock Adjustment', permission: 'Stock_Adjustment_Report' } },
            { path: 'reports/serial-sold', name: 'serial-sold-report', component: SerialSoldReport, meta: { title: 'Sold Serial Numbers', permission: 'serial_numbers_report' } },
            { path: 'reports/serial-available', name: 'serial-available-report', component: SerialAvailableReport, meta: { title: 'Available Serial Numbers', permission: 'serial_numbers_report' } },
            { path: 'reports/serial-movement', name: 'serial-movement-report', component: SerialMovementReport, meta: { title: 'Serial Movement Log', permission: 'serial_numbers_report' } },
            { path: 'reports/serial-inventory', name: 'serial-inventory-report', component: SerialInventoryReport, meta: { title: 'Product Serial Inventory', permission: 'serial_numbers_report' } },
            { path: 'reports/batch-register', name: 'batch-register-report', component: BatchRegisterReport, meta: { title: 'Batch Register', permission: 'Batch_Register_Report' } },
            // Payments family
            { path: 'reports/payments-sale', name: 'payments-sale-report', component: PaymentsReport, meta: { title: 'Payments — Sales', permission: 'Reports_payments_Sales', kind: 'sale' } },
            { path: 'reports/payments-purchase', name: 'payments-purchase-report', component: PaymentsReport, meta: { title: 'Payments — Purchases', permission: 'Reports_payments_Purchases', kind: 'purchase' } },
            { path: 'reports/payments-sales-returns', name: 'payments-sales-returns-report', component: PaymentsReport, meta: { title: 'Payments — Sales Returns', permission: 'Reports_payments_Sale_Returns', kind: 'returns_sale' } },
            { path: 'reports/payments-purchases-returns', name: 'payments-purchases-returns-report', component: PaymentsReport, meta: { title: 'Payments — Purchases Returns', permission: 'Reports_payments_purchase_Return', kind: 'returns_purchase' } },
            { path: 'reports/customers', name: 'customers-report', component: CustomersReport, meta: { title: 'Customers Report', permission: 'Reports_customers' } },
            { path: 'reports/suppliers', name: 'suppliers-report', component: SuppliersReport, meta: { title: 'Suppliers Report', permission: 'Reports_suppliers' } },
            { path: 'reports/cash-registers', name: 'cash-register-report', component: CashRegisterReport, meta: { title: 'Cash Register Report', permission: 'cash_register_report' } },
            { path: 'reports/attendance', name: 'attendance-report', component: AttendanceReport, meta: { title: 'Attendance Summary', permission: 'report_attendance_summary' } },
            { path: 'reports/service-jobs', name: 'service-jobs-report', component: ServiceJobsReport, meta: { title: 'Service Jobs Report', permission: 'service_jobs_report' } },
            { path: 'reports/checklist-completion', name: 'checklist-completion-report', component: ChecklistCompletionReport, meta: { title: 'Checklist Completion', permission: 'checklist_completion_report' } },
            { path: 'reports/maintenance-history', name: 'maintenance-history-report', component: MaintenanceHistoryReport, meta: { title: 'Customer Maintenance History', permission: 'customer_maintenance_history_report' } },
            { path: 'reports/users', name: 'users-report', component: UsersReport, meta: { title: 'Users Report', permission: 'users_report' } },
            { path: 'reports/login-activity', name: 'login-activity-report', component: LoginActivityReport, meta: { title: 'Login Activity', permission: 'report_device_management' } },
            { path: 'reports/error-logs', name: 'error-logs-report', component: ErrorLogsReport, meta: { title: 'Error Logs', permission: 'report_error_logs' } },
            { path: 'reports/top-selling-products', name: 'top-selling-products-report', component: TopSellingProductsReport, meta: { title: 'Top Selling Products & Services', permission: 'Top_products' } },
            { path: 'reports/top-customers', name: 'top-customers-report', component: TopCustomersReport, meta: { title: 'Top Customers', permission: 'Top_customers' } },
            { path: 'reports/expenses', name: 'expenses-report', component: ExpensesReport, meta: { title: 'Expenses Report', permission: 'expenses_report' } },
            { path: 'reports/deposits', name: 'deposits-report', component: DepositsReport, meta: { title: 'Deposits Report', permission: 'deposits_report' } },
            { path: 'reports/sales', name: 'sales-report', component: SalesReport, meta: { title: 'Sales Report', permission: 'Reports_sales' } },
            { path: 'reports/purchases', name: 'purchases-report', component: PurchasesReport, meta: { title: 'Purchases Report', permission: 'Reports_purchase' } },
            { path: 'reports/quantity-alerts', name: 'quantity-alerts-report', component: QuantityAlertsReport, meta: { title: 'Quantity Alerts', permission: 'Reports_quantity_alerts' } },
            { path: 'reports/stock', name: 'stock-report', component: StockReport, meta: { title: 'Stock Report', permission: 'stock_report' } },
            { path: 'reports/product', name: 'product-report', component: ProductReport, meta: { title: 'Products & Services Report', permission: 'product_report' } },
            { path: 'reports/customers/:id(\\d+)', name: 'customer-detail-report', component: CustomerDetailReport, meta: { title: 'Customer Report', permission: 'Reports_customers' } },
            { path: 'reports/suppliers/:id(\\d+)', name: 'supplier-detail-report', component: SupplierDetailReport, meta: { title: 'Supplier Report', permission: 'Reports_suppliers' } },
            { path: 'reports/product/:id(\\d+)', name: 'product-detail-report', component: ProductDetailReport, meta: { title: 'Products & Services Report', permission: 'product_report' } },
            { path: 'reports/stock/:id(\\d+)', name: 'stock-detail-report', component: StockDetailReport, meta: { title: 'Stock Report', permission: 'stock_report' } },
            { path: 'reports/users/:id(\\d+)', name: 'user-detail-report', component: UserDetailReport, meta: { title: 'User Report', permission: 'users_report' } },
            { path: 'reports/batch-history/:id(\\d+)', name: 'batch-history-report', component: BatchHistoryReport, meta: { title: 'Batch History', permission: 'Batch_Register_Report' } },
            { path: 'reports/product-sales', name: 'product-sales-report', component: ProductSalesReport, meta: { title: 'Product/Service Sales Report', permission: 'product_sales_report' } },
            { path: 'reports/products-sold-summary', name: 'products-sold-summary-report', component: ProductsSoldSummaryReport, meta: { title: 'Products & Services Sold Summary', permission: 'products_sold_summary' } },
            { path: 'reports/product-purchases', name: 'product-purchases-report', component: ProductPurchasesReport, meta: { title: 'Product Purchases Report', permission: 'product_purchases_report' } },
            { path: 'reports/seller', name: 'seller-report', component: SellerReport, meta: { title: 'Seller Report', permission: 'seller_report' } },
            { path: 'reports/transactions', name: 'transactions-report', component: TransactionsReport, meta: { title: 'Transactions', permission: 'report_transactions' } },
            { path: 'reports/internal-location', name: 'internal-location-report', component: InternalLocationReport, meta: { title: 'Internal Location', permission: 'internal_location_report' } },
            { path: 'reports/sales-by-category', name: 'sales-by-category-report', component: SalesByGroupReport, meta: { title: 'Sales by Category', permission: 'report_sales_by_category', kind: 'category' } },
            { path: 'reports/sales-by-brand', name: 'sales-by-brand-report', component: SalesByGroupReport, meta: { title: 'Sales by Brand', permission: 'report_sales_by_brand', kind: 'brand' } },
            { path: 'reports/profit-and-loss', name: 'profit-and-loss-report', component: ProfitAndLossReport, meta: { title: 'Profit and Loss', permission: 'Reports_profit' } },
            // Profit analysis — one component, dimension picked by route meta.
            { path: 'reports/profit/product', name: 'profit-by-product', component: ProfitReport, meta: { title: 'Profit by Product/Service', permission: 'Reports_profit', dimension: 'product' } },
            { path: 'reports/profit/category', name: 'profit-by-category', component: ProfitReport, meta: { title: 'Profit by Category', permission: 'Reports_profit', dimension: 'category' } },
            { path: 'reports/profit/unit', name: 'profit-by-unit', component: ProfitReport, meta: { title: 'Profit by Unit', permission: 'Reports_profit', dimension: 'unit' } },
            { path: 'reports/profit/customer', name: 'profit-by-customer', component: ProfitReport, meta: { title: 'Profit by Customer', permission: 'Reports_profit', dimension: 'customer' } },
            { path: 'reports/profit/date', name: 'profit-by-date', component: ProfitReport, meta: { title: 'Profit by Date', permission: 'Reports_profit', dimension: 'date' } },
            { path: 'reports/profit/warehouse', name: 'profit-by-warehouse', component: ProfitReport, meta: { title: 'Profit by Location', permission: 'Reports_profit', dimension: 'warehouse' } },
            { path: 'reports/analytics', name: 'analytics-report', component: AnalyticsReport, meta: { title: 'Analytics Report', permission: 'analytics_report' } },
            { path: 'reports/cash-flow', name: 'cash-flow-report', component: CashFlowReport, meta: { title: 'Cash Flow', permission: 'cash_flow_report' } },
            { path: 'reports/stock-transfer', name: 'stock-transfer-report', component: StockTransferReport, meta: { title: 'Stock Transfer', permission: 'Stock_Transfer_Report' } },
            { path: 'reports/return-ratio', name: 'return-ratio-report', component: ReturnRatioReport, meta: { title: 'Return Ratio', permission: 'return_ratio_report' } },
            { path: 'reports/stock-aging', name: 'stock-aging-report', component: StockAgingReport, meta: { title: 'Stock Aging', permission: 'Stock_Aging_Report' } },
            { path: 'reports/inventory-valuation-summary', name: 'inventory-valuation-summary-report', component: InventoryValuationSummaryReport, meta: { title: 'Inventory Valuation', permission: 'inventory_valuation' } },
            { path: 'reports/stock-inventory-valuation', name: 'stock-inventory-valuation-report', component: StockInventoryValuationReport, meta: { title: 'Stock Inventory Valuation', permission: 'Stock_Inventory_Valuation' } },
            { path: 'reports/warehouse', name: 'warehouse-report', component: WarehouseReport, meta: { title: 'Location Report', permission: 'Warehouse_report' } },
            // People
            { path: 'customers', name: 'customers', component: Customers, meta: { title: 'Customers', permission: 'Customers_view' } },
            { path: 'customers/import', name: 'customers-import', component: ImportCustomers, meta: { title: 'Import Customers', permission: 'customers_import' } },
            { path: 'customers/create', name: 'customer-create', component: CustomerForm, meta: { title: 'Add Customer', permission: 'Customers_add' } },
            // Edit permission isn't gated client-side in legacy; list access + server checks.
            { path: 'customers/:id/edit', name: 'customer-edit', component: CustomerForm, meta: { title: 'Edit Customer', permission: 'Customers_view' } },
            { path: 'customers/:id/details', name: 'customer-details', component: CustomerDetails, meta: { title: 'Customer Details', permission: 'Customers_view' } },
            // The Customer Ledger page was merged into Customer Details; old links / bookmarks land there.
            { path: 'customers/:id/ledger', redirect: to => `/customers/${to.params.id}/details` },
            { path: 'suppliers', name: 'suppliers', component: Suppliers, meta: { title: 'Suppliers', permission: 'Suppliers_view' } },
            { path: 'suppliers/import', name: 'suppliers-import', component: ImportSuppliers, meta: { title: 'Import Suppliers', permission: 'Suppliers_import' } },
            { path: 'suppliers/create', name: 'supplier-create', component: SupplierForm, meta: { title: 'Add Supplier', permission: 'Suppliers_add' } },
            { path: 'suppliers/:id/edit', name: 'supplier-edit', component: SupplierForm, meta: { title: 'Edit Supplier', permission: 'Suppliers_view' } },
            { path: 'suppliers/:id/details', name: 'supplier-details', component: SupplierDetails, meta: { title: 'Supplier Details', permission: 'Suppliers_view' } },
            { path: 'users', name: 'users', component: Users, meta: { title: 'Users', permission: 'users_view' } },
            { path: 'users/create', name: 'user-create', component: UserForm, meta: { title: 'Add User', permission: 'users_add' } },
            { path: 'users/:id/edit', name: 'user-edit', component: UserForm, meta: { title: 'Edit User', permission: 'users_view' } },
            // HRM
            { path: 'hrm/companies', name: 'hrm-companies', component: Companies, meta: { title: 'Companies', permission: 'company' } },
            { path: 'hrm/departments', name: 'hrm-departments', component: Departments, meta: { title: 'Departments', permission: 'department' } },
            { path: 'hrm/designations', name: 'hrm-designations', component: Designations, meta: { title: 'Designations', permission: 'designation' } },
            { path: 'hrm/holidays', name: 'hrm-holidays', component: Holidays, meta: { title: 'Holidays', permission: 'holiday' } },
            { path: 'hrm/office-shifts', name: 'hrm-office-shifts', component: OfficeShifts, meta: { title: 'Office Shifts', permission: 'office_shift' } },
            // Assets
            // Literal segments first - an `assets/:id` route would otherwise
            // swallow dashboard, reports and the rest as asset ids.
            // Manufacturing MRP. Literal segments before the :id routes.
            { path: 'mrp', name: 'mrp', component: MrpDashboard, meta: { title: 'Manufacturing', permission: 'mrp_production' } },
            { path: 'mrp/production-orders', name: 'mrp-orders', component: MrpProductionOrders, meta: { title: 'Production Orders', permission: 'mrp_production' } },
            { path: 'mrp/production-orders/create', name: 'mrp-order-create', component: MrpProductionOrderForm, meta: { title: 'New Production Order', permission: 'mrp_production' } },
            { path: 'mrp/production-orders/:id/edit', name: 'mrp-order-edit', component: MrpProductionOrderForm, meta: { title: 'Edit Production Order', permission: 'mrp_production' } },
            { path: 'mrp/production-orders/:id', name: 'mrp-order-details', component: MrpProductionOrderDetails, meta: { title: 'Production Order', permission: 'mrp_production' } },
            { path: 'mrp/work-orders', name: 'mrp-work-orders', component: MrpWorkOrders, meta: { title: 'Shop Floor', permission: 'mrp_production' } },
            { path: 'mrp/boms', name: 'mrp-boms', component: MrpBoms, meta: { title: 'Bills of Materials', permission: 'mrp_boms' } },
            { path: 'mrp/boms/create', name: 'mrp-bom-create', component: MrpBomForm, meta: { title: 'New BOM', permission: 'mrp_boms' } },
            { path: 'mrp/boms/:id/edit', name: 'mrp-bom-edit', component: MrpBomForm, meta: { title: 'Edit BOM', permission: 'mrp_boms' } },
            { path: 'mrp/work-centers', name: 'mrp-work-centers', component: MrpWorkCenters, meta: { title: 'Work Centres', permission: 'mrp_boms' } },
            { path: 'mrp/quality', name: 'mrp-quality', component: MrpQualityChecks, meta: { title: 'Quality Control', permission: 'mrp_quality' } },
            { path: 'mrp/planning', name: 'mrp-planning', component: MrpPlanning, meta: { title: 'MRP Planning', permission: 'mrp_planning' } },
            { path: 'mrp/reports', name: 'mrp-reports', component: MrpReports, meta: { title: 'Manufacturing Reports', permission: 'mrp_reports' } },

            // Shopify. Literal segments before `stores/:id`.
            { path: 'shopify', name: 'shopify', component: ShopifyDashboard, meta: { title: 'Shopify', permission: 'shopify_stores' } },
            { path: 'shopify/stores', name: 'shopify-stores', component: ShopifyStores, meta: { title: 'Shopify Stores', permission: 'shopify_stores' } },
            { path: 'shopify/sync', name: 'shopify-sync', component: ShopifySyncCenter, meta: { title: 'Sync Centre', permission: 'shopify_sync' } },
            { path: 'shopify/mappings', name: 'shopify-mappings', component: ShopifyMappings, meta: { title: 'Shopify Mappings', permission: 'shopify_sync' } },
            { path: 'shopify/logs', name: 'shopify-logs', component: ShopifyLogs, meta: { title: 'Shopify Logs', permission: 'shopify_logs' } },
            { path: 'shopify/stores/:id', name: 'shopify-store-details', component: ShopifyStoreDetails, meta: { title: 'Shopify Store', permission: 'shopify_stores' } },
            { path: 'assets/dashboard', name: 'assets-dashboard', component: AssetsDashboard, meta: { title: 'Asset Dashboard', permission: 'assets' } },
            { path: 'assets/assignments', name: 'asset-assignments', component: AssetAssignments, meta: { title: 'Assignments', permission: 'asset_assignments' } },
            { path: 'assets/maintenance', name: 'asset-maintenance', component: AssetMaintenance, meta: { title: 'Asset Maintenance', permission: 'asset_maintenance' } },
            { path: 'assets/transfers', name: 'asset-transfers', component: AssetTransfers, meta: { title: 'Asset Transfers', permission: 'asset_transfers' } },
            { path: 'assets/depreciation', name: 'asset-depreciation', component: AssetDepreciation, meta: { title: 'Depreciation', permission: 'asset_reports' } },
            { path: 'assets/reports', name: 'asset-reports', component: AssetReports, meta: { title: 'Asset Reports', permission: 'asset_reports' } },
            { path: 'assets', name: 'assets', component: Assets, meta: { title: 'Assets', permission: 'assets' } },
            { path: 'assets/create', name: 'asset-create', component: AssetForm, meta: { title: 'Add Asset', permission: 'assets' } },
            { path: 'assets/:id/edit', name: 'asset-edit', component: AssetForm, meta: { title: 'Edit Asset', permission: 'assets' } },
            { path: 'assets/categories', name: 'asset-categories', component: AssetCategories, meta: { title: 'Asset Categories', permission: 'assets' } },
            { path: 'assets/due', name: 'assets-due', component: DueAssets, meta: { title: 'Due Assets', permission: 'assets' } },
            { path: 'assets/:id', name: 'asset-details', component: AssetDetails, meta: { title: 'Asset', permission: 'assets' } },
            { path: 'subscriptions', name: 'subscriptions', component: Subscriptions, meta: { title: 'Subscriptions', permission: 'subscription_product' } },
            { path: 'subscriptions/create', name: 'subscription-create', component: SubscriptionForm, meta: { title: 'Create Subscription', permission: 'subscription_product' } },
            { path: 'subscriptions/:id(\\d+)', name: 'subscription-details', component: SubscriptionDetails, meta: { title: 'Subscription Details', permission: 'subscription_product' } },
            { path: 'bookings/calendar', name: 'booking-calendar', component: BookingCalendar, meta: { title: 'Booking Calendar', permission: 'bookings' } },
            { path: 'service/jobs', name: 'service-jobs', component: ServiceJobsList, meta: { title: 'Service Jobs', permission: 'service_jobs' } },
            { path: 'service/daily', name: 'daily-tasks', component: () => import('../pages/service/DailyTasks.vue'), meta: { title: 'Tasks', permission: 'daily_tasks' } },
            { path: 'service/jobs/create', name: 'service-job-create', component: ServiceJobForm, meta: { title: 'Create Service Job', permission: 'service_jobs' } },
            { path: 'service/jobs/edit/:id(\\d+)', name: 'service-job-edit', component: ServiceJobForm, meta: { title: 'Edit Service Job', permission: 'service_jobs' } },
            { path: 'service/jobs/details/:id(\\d+)', name: 'service-job-details', component: ServiceJobDetails, meta: { title: 'Service Job Details', permission: 'service_jobs' } },
            { path: 'service/technicians', name: 'service-technicians', component: ServiceTechnicians, meta: { title: 'Operators', permission: 'service_jobs' } },
            { path: 'service/checklist-categories', name: 'service-checklist-categories', component: ServiceChecklistCategories, meta: { title: 'Checklist Categories', permission: 'service_jobs' } },
            { path: 'service/checklists', name: 'service-checklists', component: ServiceChecklists, meta: { title: 'Checklist Items', permission: 'service_jobs' } },
            { path: 'service/history', name: 'service-history', component: CustomerMaintenanceHistory, meta: { title: 'Maintenance History', permission: 'service_jobs' } },
            { path: 'permissions', name: 'permissions', component: GroupPermissions, meta: { title: 'Group Permissions', permission: 'permissions_view' } },
            { path: 'permissions/create', name: 'permission-create', component: PermissionForm, meta: { title: 'Create Permission', permission: 'permissions_add' } },
            { path: 'permissions/:id(\\d+)/edit', name: 'permission-edit', component: PermissionForm, meta: { title: 'Edit Permission', permission: 'permissions_edit' } },
            { path: 'store/settings', name: 'store-settings', component: StoreSettings, meta: { title: 'Store Settings', permission: 'Store_settings_view', scope: 'store' } },
            { path: 'store/payment-gateway', name: 'store-payment-gateway', component: StorePaymentGateway, meta: { title: 'Payment Gateway', permission: 'payment_gateway' } },
            { path: 'store/orders', name: 'store-orders', component: StoreOrders, meta: { title: 'Online Orders', permission: 'Orders_view' } },
            { path: 'store/orders/:id(\\d+)', name: 'store-order-show', component: StoreOrderShow, meta: { title: 'Order', permission: 'Orders_view' } },
            { path: 'store/collections', name: 'store-collections', component: StoreCollections, meta: { title: 'Collections', permission: 'Collections_view' } },
            { path: 'store/collections/create', name: 'store-collection-create', component: StoreCollectionForm, meta: { title: 'New Collection', permission: 'Collections_view' } },
            { path: 'store/collections/edit/:id(\\d+)', name: 'store-collection-edit', component: StoreCollectionForm, meta: { title: 'Edit Collection', permission: 'Collections_view' } },
            { path: 'store/messages', name: 'store-messages', component: StoreMessages, meta: { title: 'Messages', permission: 'Messages_view' } },
            { path: 'store/invite-codes', name: 'store-invite-codes', component: StoreInviteCodes, meta: { title: 'Invite Codes', permission: 'Store_settings_view' } },
            { path: 'store/flash-sales', name: 'store-flash-sales', component: StoreFlashSales, meta: { title: 'Flash Sales', permission: 'Store_settings_view' } },
            { path: 'store/subscribers', name: 'store-subscribers', component: StoreSubscribers, meta: { title: 'Subscribers', permission: 'Subscribers_view' } },
            { path: 'store/quote-requests', name: 'store-quote-requests', component: StoreQuoteRequests, meta: { title: 'Quote Requests', permission: 'Orders_view' } },
            { path: 'store/reviews', name: 'store-reviews', component: StoreReviews, meta: { title: 'Product Reviews', permission: 'Store_settings_view' } },
            { path: 'store/returns', name: 'store-returns', component: StoreReturns, meta: { title: 'Returns Requests', permission: 'Orders_view' } },
            // Pages and Menus: Website Management (2026-10-06).
            { path: 'store/menus', name: 'store-menus', redirect: '/website/admin?tab=menu' },
            { path: 'store/coupons', name: 'store-coupons', component: StoreCoupons, meta: { title: 'Coupons', permission: 'Store_settings_view' } },
            { path: 'store/tax-rates', name: 'store-tax-rates', component: StoreTaxRates, meta: { title: 'Tax Rates', permission: 'Store_settings_view' } },
            { path: 'store/pending-customers', name: 'store-pending-customers', component: StorePendingCustomers, meta: { title: 'Pending Customers', permission: 'Store_settings_view' } },
            { path: 'store/pages', name: 'store-pages', redirect: '/website/admin?tab=pages' },
            { path: 'store/popups', name: 'store-popups', component: StorePopups, meta: { title: 'Popup Messages', permission: 'Store_settings_view' } },
            { path: 'store/shipping-methods', name: 'store-shipping-methods', component: StoreShippingMethods, meta: { title: 'Shipping Methods', permission: 'Store_settings_view' } },
            { path: 'store/shipping-zones', name: 'store-shipping-zones', component: StoreShippingZones, meta: { title: 'Shipping Zones', permission: 'Store_settings_view' } },
            { path: 'intranet', name: 'intranet-home', component: IntranetHome, meta: { title: 'Intranet', permission: 'intranet_view' } },
            { path: 'intranet/news', name: 'intranet-news', component: IntranetNewsList, meta: { title: 'Intranet News', permission: 'intranet_view' } },
            { path: 'intranet/news/:id(\\d+)', name: 'intranet-news-show', component: IntranetNewsShow, meta: { title: 'Intranet News', permission: 'intranet_view' } },
            { path: 'intranet/pages/:slug', name: 'intranet-page', component: IntranetPageShow, meta: { title: 'Intranet', permission: 'intranet_view' } },
            { path: 'intranet/files', name: 'intranet-files', component: IntranetFiles, meta: { title: 'Intranet Files', permission: 'intranet_view' } },
            { path: 'intranet/gallery', name: 'intranet-gallery', component: IntranetGallery, meta: { title: 'Intranet Gallery', permission: 'intranet_view' } },
            { path: 'intranet/gallery/:id(\\d+)', name: 'intranet-album', component: IntranetAlbumShow, meta: { title: 'Intranet Gallery', permission: 'intranet_view' } },
            { path: 'intranet/calendar', name: 'intranet-calendar', component: IntranetCalendar, meta: { title: 'Intranet Calendar', permission: 'intranet_view' } },
            { path: 'intranet-admin/news', name: 'intranet-admin-news', component: IntranetAdminNews, meta: { title: 'Intranet Management - News', permission: 'intranet_manage' } },
            { path: 'intranet-admin/files', name: 'intranet-admin-files', component: IntranetAdminFiles, meta: { title: 'Intranet Management - Files', permission: 'intranet_manage' } },
            { path: 'intranet-admin/gallery', name: 'intranet-admin-gallery', component: IntranetAdminGallery, meta: { title: 'Intranet Management - Gallery', permission: 'intranet_manage' } },
            { path: 'intranet-admin/events', name: 'intranet-admin-events', component: IntranetAdminEvents, meta: { title: 'Intranet Management - Events', permission: 'intranet_manage' } },
            { path: 'intranet-admin/pages', name: 'intranet-admin-pages', component: IntranetAdminPages, meta: { title: 'Intranet Management - Pages', permission: 'intranet_manage' } },
            // Website Management (split from the Store, 2026-10-06): the Store Settings page in
            // its "website" scope, one route per tab (= one menu entry each), + Gallery / Portfolio.
            { path: 'website', redirect: '/website/front-page' },
            { path: 'website/front-page', name: 'website-front-page', component: StoreSettings, meta: { title: 'Website · Front page', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'front_page' } },
            { path: 'website/homepage', name: 'website-homepage', component: StoreSettings, meta: { title: 'Website · Homepage blocks', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'homepage', sub: 'blocks' } },
            { path: 'website/pages', name: 'website-pages', component: StoreSettings, meta: { title: 'Website · Pages', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'homepage', sub: 'pages' } },
            { path: 'website/menus', name: 'website-menus', component: StoreSettings, meta: { title: 'Website · Menus', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'homepage', sub: 'menu' } },
            { path: 'website/hero', name: 'website-hero', component: StoreSettings, meta: { title: 'Website · Hero', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'hero' } },
            // The one menu entry: opens on the Front page tab (the other routes above stay as deep links).
            { path: 'website/settings', name: 'website-settings', component: StoreSettings, meta: { title: 'Website · Settings', permission: 'Store_settings_view', scope: 'website', superAdminOnly: true, tab: 'front_page' } },
            // Gallery: its own module since 2026-10-06.
            { path: 'gallery', name: 'gallery', component: StoreGallery, meta: { title: 'Gallery', permission: 'Store_settings_view' } },
            { path: 'website/admin', name: 'website-admin', component: () => import('../pages/website/AdminWebsite.vue'), meta: { title: 'Admin_Website', permission: 'website_content' } },
            { path: 'website/content', redirect: '/website/admin' },
            { path: 'website/gallery', redirect: '/gallery' },
            // One Portfolio (the module) since 2026-10-06: the old store screen redirects there.
            { path: 'website/portfolio', redirect: '/portfolio/photos' },
            { path: 'store/portfolio', redirect: '/portfolio/photos' },
            { path: 'portfolio/works', redirect: '/portfolio/photos' },
            { path: 'store/gallery', redirect: '/gallery' },
            // Forms module (2026-10-24).
            { path: 'forms', name: 'forms', component: FormsList, meta: { title: 'Forms', permission: ['forms_view', 'forms_manage'] } },
            { path: 'forms/report', name: 'forms-report', component: FormsReport, meta: { title: 'Forms_Report', permission: ['forms_view', 'forms_manage'] } },
            { path: 'forms/dashboard', name: 'forms-dashboard', component: FormsDashboard, meta: { title: 'Forms dashboard', permission: ['forms_view', 'forms_manage'] } },
            { path: 'forms/:id/edit', name: 'form-edit', component: FormBuilder, meta: { title: 'Form', permission: 'forms_manage' } },
            { path: 'forms/:id/submissions', name: 'form-submissions', component: FormSubmissions, meta: { title: 'Form submissions', permission: ['forms_view', 'forms_manage'] } },
            // Portfolio module: one page, one route per tab (= one menu entry each).
            { path: 'portfolio', redirect: '/portfolio/sections' },
            { path: 'portfolio/sections', name: 'portfolio-sections', component: PortfolioAdmin, meta: { title: 'Portfolio · Home sections', permission: 'portfolio_manage', tab: 'sections' } },
            { path: 'portfolio/photos', name: 'portfolio-works', component: PortfolioAdmin, meta: { title: 'Portfolio · Photos', permission: 'portfolio_manage', tab: 'projects' } },
            { path: 'portfolio/categories', name: 'portfolio-categories', component: PortfolioAdmin, meta: { title: 'Portfolio · Categories', permission: 'portfolio_manage', tab: 'categories' } },
            // Website moved into Portfolio -> Settings (theme, logo, menu, pages...).
            { path: 'portfolio/website', redirect: '/portfolio/settings' },
            { path: 'portfolio/settings', name: 'portfolio-settings', component: PortfolioSettings, meta: { title: 'Portfolio · Settings', permission: 'portfolio_manage' } },
            { path: 'portfolio/catalogs', name: 'portfolio-catalogs', component: CatalogsList, meta: { title: 'Tablet catalogs', permission: 'portfolio_manage' } },
            { path: 'portfolio/catalogs/:id', name: 'portfolio-catalog', component: CatalogEditor, meta: { title: 'Tablet catalog', permission: 'portfolio_manage' } },
            { path: 'portfolio/messages', name: 'portfolio-messages', component: PortfolioAdmin, meta: { title: 'Portfolio · Messages', permission: 'portfolio_manage', tab: 'messages' } },
            { path: 'email-office/settings', name: 'email-office-settings', component: EmailOfficeSettings, meta: { title: 'Email Office settings', permission: 'email_office_manage' } },
            { path: 'email-office/received', name: 'email-office-received', component: EmailOfficeList, props: { direction: 'in' }, meta: { title: 'Email received', permission: 'email_office_view' } },
            { path: 'email-office/sent', name: 'email-office-sent', component: EmailOfficeList, props: { direction: 'out' }, meta: { title: 'Email sent', permission: 'email_office_view' } },
            { path: 'helpdesk/dashboard', name: 'helpdesk-dashboard', component: HelpdeskDashboard, meta: { title: 'Helpdesk', permission: 'helpdesk_view' } },
            { path: 'helpdesk/tickets', name: 'helpdesk-tickets', component: HelpdeskTickets, meta: { title: 'Tickets', permission: 'helpdesk_view' } },
            { path: 'helpdesk/tickets/:id', name: 'helpdesk-ticket', component: HelpdeskTicket, meta: { title: 'Ticket', permission: 'helpdesk_view' } },
            { path: 'helpdesk/settings', name: 'helpdesk-settings', component: HelpdeskSettings, meta: { title: 'Helpdesk settings', permission: 'helpdesk_manage' } },
            { path: 'helpdesk/my', name: 'helpdesk-my', component: HelpdeskMyTickets, meta: { title: 'My tickets' } },
            { path: 'store/banners', name: 'store-banners', component: StoreBanners, meta: { title: 'Banners', permission: 'Banners_view' } },
            { path: 'store/banners/edit/:id', name: 'store-banner-edit', component: StoreBannerForm, meta: { title: 'Banner', permission: 'Banners_view' } },
            { path: 'realestate/dashboard', name: 'realestate-dashboard', component: () => import('../pages/realestate/RealEstateDashboard.vue'), meta: { title: 'Real Estate Dashboard', permission: 'realestate_properties' } },
            { path: 'realestate/properties', name: 'realestate-properties', component: Properties, meta: { title: 'Properties', permission: 'realestate_properties' } },
            { path: 'realestate/properties/create', name: 'realestate-property-create', component: PropertyForm, meta: { title: 'Add Property', permission: 'realestate_properties' } },
            { path: 'realestate/properties/edit/:id(\\d+)', name: 'realestate-property-edit', component: PropertyForm, meta: { title: 'Edit Property', permission: 'realestate_properties' } },
            { path: 'realestate/categories', name: 'realestate-categories', component: PropertyCategories, meta: { title: 'Property Categories', permission: 'realestate_categories' } },
            { path: 'realestate/inquiries', name: 'realestate-inquiries', component: PropertyInquiries, meta: { title: 'Property Inquiries', permission: 'realestate_inquiries' } },
            { path: 'reports/ai-reports', name: 'ai-reports', component: AiReports, meta: { title: 'AI Reports', permission: 'AI_Reports' } },
            { path: 'reports/sales-3d-dashboard', name: 'sales-3d-dashboard', component: Sales3DDashboard, meta: { title: '3D Sales Dashboard', permission: 'sales_3d_dashboard' } },
            { path: 'accounting-v2/dashboard', name: 'accounting-v2-dashboard', component: AccountingDashboard, meta: { title: 'Accounting Dashboard', permission: 'accounting_dashboard' } },
            { path: 'accounting-v2/chart-of-accounts', name: 'accounting-v2-coa', component: ChartOfAccounts, meta: { title: 'Chart of Accounts', permission: 'chart_of_accounts' } },
            { path: 'accounting-v2/journal-entries', name: 'accounting-v2-journal-entries', component: JournalEntries, meta: { title: 'Journal Entries', permission: 'journal_entries' } },
            { path: 'accounting-v2/reports/trial-balance', name: 'accounting-v2-trial-balance', component: TrialBalance, meta: { title: 'Trial Balance', permission: 'journal_entries' } },
            { path: 'accounting-v2/reports/profit-and-loss', name: 'accounting-v2-profit-loss', component: ProfitAndLossV2, meta: { title: 'Profit and Loss', permission: 'journal_entries' } },
            { path: 'accounting-v2/reports/balance-sheet', name: 'accounting-v2-balance-sheet', component: BalanceSheet, meta: { title: 'Balance Sheet', permission: 'journal_entries' } },
            { path: 'accounting-v2/reports/tax-report', name: 'accounting-v2-tax-report', component: TaxReportV2, meta: { title: 'Tax Summary Report', permission: 'accounting_tax_report' } },
            { path: 'meeting/dashboard', name: 'meeting-dashboard', component: MeetingDashboard, meta: { title: 'Meeting Dashboard', permission: 'meeting' } },
            { path: 'meeting/details/:id(\\d+)', name: 'meeting-details', component: MeetingDetails, meta: { title: 'Meeting Details', permission: 'meeting' } },
            { path: 'meeting/calendar', name: 'meeting-calendar', component: MeetingCalendar, meta: { title: 'Meeting Calendar', permission: 'meeting' } },
            { path: 'meeting/reports', name: 'meeting-reports', component: MeetingReports, meta: { title: 'Meeting Reports', permission: 'meeting_report' } },
            { path: 'ewallet/dashboard', name: 'ewallet-dashboard', component: WalletDashboard, meta: { title: 'E-Wallet Dashboard', permission: 'ewallet' } },
            { path: 'ewallet/items', name: 'ewallet-items', component: WalletItems, meta: { title: 'Wallet Items', permission: 'ewallet' } },
            { path: 'ewallet/settings', name: 'ewallet-settings', component: WalletSettings, meta: { title: 'E-Wallet Settings', permission: 'ewallet' } },
            { path: 'recruit/dashboard', name: 'recruit-dashboard', component: RecruitDashboard, meta: { title: 'Recruit Dashboard', permission: 'recruit_job' } },
            { path: 'recruit/jobs', name: 'recruit-jobs', component: RecruitJobs, meta: { title: 'Jobs', permission: 'recruit_job' } },
            { path: 'recruit/categories', name: 'recruit-categories', component: RecruitCategories, meta: { title: 'Job Categories', permission: 'recruit_category' } },
            { path: 'recruit/candidates', name: 'recruit-candidates', component: RecruitCandidates, meta: { title: 'Candidates', permission: 'recruit_candidate' } },
            { path: 'recruit/applications', name: 'recruit-applications', component: RecruitApplications, meta: { title: 'Applications', permission: 'recruit_application' } },
            { path: 'recruit/interviews', name: 'recruit-interviews', component: RecruitInterviews, meta: { title: 'Interviews', permission: 'recruit_interview' } },
            { path: 'recruit/reports', name: 'recruit-reports', component: RecruitReports, meta: { title: 'Recruit Reports', permission: 'recruit_job' } },
            { path: 'commissions/programs', name: 'commission-programs', component: CommissionPrograms, meta: { title: 'Commission Programs', permission: 'commissions_view' } },
            { path: 'commissions/agents', name: 'commission-agents', component: SalesAgents, meta: { title: 'Sales Agents', permission: 'commissions_view' } },
            { path: 'commissions/rules', name: 'commission-rules', component: CommissionRules, meta: { title: 'Commission Rules', permission: 'commissions_view' } },
            { path: 'commissions/receipts', name: 'commission-receipts', component: CommissionReceipts, meta: { title: 'Commission Receipts', permission: 'commissions_view' } },
            { path: 'commissions/report', name: 'commission-report', component: CommissionReport, meta: { title: 'Commission Report', permission: 'commissions_view' } },
            // Bookings
            { path: 'bookings', name: 'bookings', component: Bookings, meta: { title: 'Bookings', permission: 'bookings' } },
            { path: 'bookings/create', name: 'booking-create', component: BookingForm, meta: { title: 'Create Booking', permission: 'bookings' } },
            { path: 'bookings/online', name: 'booking-online', component: OnlineBooking, meta: { title: 'Online Booking', permission: 'bookings' } },
            { path: 'bookings/:id(\\d+)/edit', name: 'booking-edit', component: BookingForm, meta: { title: 'Edit Booking', permission: 'bookings' } },
            { path: 'kitchen-display', name: 'kitchen-display', component: KitchenDisplay, meta: { title: 'Kitchen Display', permission: 'kitchen_display_view' } },
            { path: 'kitchen/report', name: 'kitchen-report', component: KitchenReport, meta: { title: 'Kitchen Report', permission: 'kitchen_display_view' } },
            { path: 'bookings/trays', name: 'booking-trays', component: Trays, meta: { title: 'Trays', permission: 'trays' } },
            { path: 'meetings', name: 'meetings', component: Meetings, meta: { title: 'Meetings', permission: 'meeting' } },
            // Knowledge base
            { path: 'profile', name: 'profile', component: Profile, meta: { title: 'Profile' } },
            { path: 'kb', name: 'kb', component: KnowledgeBase, meta: { title: 'Knowledge Base', permission: 'knowledge_base_view' } },
            { path: 'kb/groups', name: 'kb-groups', component: KnowledgeBaseGroups, meta: { title: 'Article Groups', permission: 'knowledge_base_view' } },
            // Backend policy gates create/update/delete on knowledge_base_view too —
            // there is no knowledge_base_manage permission anywhere in the system.
            { path: 'kb/articles/create', name: 'kb-article-create', component: KnowledgeBaseArticleForm, meta: { title: 'New Article', permission: 'knowledge_base_view' } },
            { path: 'kb/articles/:id/edit', name: 'kb-article-edit', component: KnowledgeBaseArticleForm, meta: { title: 'Edit Article', permission: 'knowledge_base_view' } },
            { path: 'kb/articles/:id', name: 'kb-article', component: KnowledgeBaseArticle, meta: { title: 'Article', permission: 'knowledge_base_view' } },
            // Projects
            // Literal segments first — a `projects/:id` route would otherwise
            // read "dashboard" as a project id.
            { path: 'projects/dashboard', name: 'projects-dashboard', component: ProjectsDashboard, meta: { title: 'Projects Dashboard', permission: 'projects' } },
            { path: 'projects/milestones', name: 'project-milestones', component: ProjectMilestones, meta: { title: 'Milestones', permission: 'project_milestones' } },
            { path: 'projects/timesheets', name: 'project-timesheets', component: ProjectTimesheets, meta: { title: 'Timesheets', permission: 'project_timesheets' } },
            { path: 'projects/reports', name: 'project-reports', component: ProjectReports, meta: { title: 'Project Reports', permission: 'project_reports' } },
            { path: 'tasks/board', name: 'task-board', component: TaskBoard, meta: { title: 'Task Board', permission: 'tasks' } },
            { path: 'projects', name: 'projects', component: Projects, meta: { title: 'Projects', permission: 'projects' } },
            { path: 'projects/create', name: 'project-create', component: ProjectForm, meta: { title: 'Add Project', permission: 'projects' } },
            // One project = its own workspace with tabs (2026-11-19, like Asana).
            { path: 'projects/:id(\\d+)', name: 'project-detail', component: ProjectDetail, meta: { title: 'Project', permission: 'projects' } },
      // A member's own projects, whatever company (2026-11-22): no permission, the server checks the membership.
      { path: 'mis-proyectos', name: 'my-projects', component: MyProjects, meta: { title: 'Mis proyectos' } },
      // A member opens the whole project, like its manager, read only (2026-11-22): ProjectDetail in member mode.
      { path: 'mis-proyectos/:id(\\d+)', name: 'my-project', component: ProjectDetail, props: { member: true }, meta: { title: 'Mis proyectos' } },
            { path: 'projects/:id/edit', name: 'project-edit', component: ProjectForm, meta: { title: 'Edit Project', permission: 'projects' } },
            { path: 'tasks', name: 'tasks', component: Tasks, meta: { title: 'Tasks', permission: 'tasks' } },
            { path: 'tasks/create', name: 'task-create', component: TaskForm, meta: { title: 'Add Task', permission: 'tasks' } },
            { path: 'tasks/:id/edit', name: 'task-edit', component: TaskForm, meta: { title: 'Edit Task', permission: 'tasks' } },
            { path: 'promotions', name: 'promotions', component: Promotions, meta: { title: 'Promotions', permission: 'promotion' } },
            { path: 'promotions/create', name: 'promotion-create', component: PromotionForm, meta: { title: 'Add Promotion', permission: 'promotion' } },
            { path: 'promotions/:id(\\d+)/edit', name: 'promotion-edit', component: PromotionForm, meta: { title: 'Edit Promotion', permission: 'promotion' } },
            { path: 'promotions/usages', name: 'promotion-usages', component: PromotionUsages, meta: { title: 'Promotion Usage Report', permission: 'promotion' } },
            // Sales > Sales Contracts (customer contracts + recurring invoices).
            { path: 'sales-contracts', name: 'sales-contracts', component: SalesContracts, meta: { title: 'Sales Contracts', permission: 'sales_contracts_view' } },
            { path: 'sales-contracts/create', name: 'sales-contract-create', component: SalesContractForm, meta: { title: 'New Sales Contract', permission: 'sales_contracts_add' } },
            { path: 'sales-contracts/:id(\\d+)/edit', name: 'sales-contract-edit', component: SalesContractForm, meta: { title: 'Edit Sales Contract', permission: 'sales_contracts_edit' } },
            { path: 'sales-contracts/:id(\\d+)', name: 'sales-contract-view', component: SalesContractView, meta: { title: 'Sales Contract', permission: 'sales_contracts_view' } },
            { path: 'contracts', name: 'contracts', component: HrContractsList, meta: { title: 'Employee Contracts', permission: 'hr_contracts' } },
            { path: 'hrm/contract-templates', name: 'hr-contract-templates', component: HrContractTemplates, meta: { title: 'Contract Templates', permission: 'hr_contracts' } },
            // Folders, upload, preview and versions all live on one page — the
            // archive is a workspace, not a list + detail pair.
            { path: 'documents', name: 'documents', component: DocumentArchive, meta: { title: 'Document Archive', permission: 'documents_view' } },
            // Vehicle & Fleet Management. `create` is declared before the
            // :id route so it is never read as a vehicle id.
            { path: 'fleet/dashboard', name: 'fleet-dashboard', component: FleetDashboard, meta: { title: 'Fleet Dashboard', permission: 'fleet_vehicles_view' } },
            { path: 'fleet/values', name: 'fleet-values', component: () => import('../pages/fleet/BusValues.vue'), meta: { title: 'Fleet_Values', permission: 'fleet_vehicles_edit' } },
            { path: 'fleet/vehicles', name: 'fleet-vehicles', component: Vehicles, meta: { title: 'Vehicles', permission: 'fleet_vehicles_view' } },
            { path: 'fleet/vehicles/create', name: 'fleet-vehicle-create', component: VehicleForm, meta: { title: 'Add Vehicle', permission: 'fleet_vehicles_add' } },
            { path: 'fleet/vehicles/:id(\\d+)/edit', name: 'fleet-vehicle-edit', component: VehicleForm, meta: { title: 'Edit Vehicle', permission: 'fleet_vehicles_edit' } },
            { path: 'fleet/vehicles/:id(\\d+)', name: 'fleet-vehicle', component: VehicleDetails, meta: { title: 'Vehicle', permission: 'fleet_vehicles_view' } },
            { path: 'fleet/maintenance', name: 'fleet-maintenance', component: FleetMaintenance, meta: { title: 'Fleet Maintenance', permission: 'fleet_maintenance' } },
            { path: 'fleet/fuel-logs', name: 'fleet-fuel-logs', component: FleetFuelLogs, meta: { title: 'Fuel Logs', permission: 'fleet_fuel' } },
            { path: 'fleet/assignments', name: 'fleet-assignments', component: FleetAssignments, meta: { title: 'Vehicle Assignments', permission: 'fleet_assignments' } },
            { path: 'fleet/reports', name: 'fleet-reports', component: FleetReports, meta: { title: 'Fleet Reports', permission: 'fleet_reports' } },
            // Transport (2026-11-01): trips with their crew, routes and locations, active staff.
            { path: 'transport/trips', name: 'transport-trips', component: () => import('../pages/transport/TransportTrips.vue'), meta: { title: 'Trips', permission: ['transport_view', 'transport_manage'] } },
            { path: 'transport/routes', name: 'transport-routes', component: () => import('../pages/transport/TransportRoutes.vue'), meta: { title: 'Routes and locations', permission: ['transport_view', 'transport_manage'] } },
            { path: 'transport/staff', name: 'transport-staff', component: () => import('../pages/transport/TransportStaff.vue'), meta: { title: 'Active staff', permission: ['transport_view', 'transport_manage'] } },
            { path: 'transport/today', name: 'transport-today', component: () => import('../pages/transport/TransportToday.vue'), meta: { title: 'Transport_Today', permission: 'transport_supervise' } },
            { path: 'transport/passengers', name: 'transport-passengers', component: () => import('../pages/transport/TransportPassengers.vue'), meta: { title: 'Transport_Passengers', permission: ['transport_profit', 'transport_aurasoft_import'] } },
            { path: 'transport/aurasoft', name: 'transport-aurasoft', component: () => import('../pages/transport/TransportAuraSoft.vue'), meta: { title: 'Transport_AuraSoft', permission: 'transport_aurasoft_import' } },
            { path: 'transport/movil', name: 'transport-mobile', component: () => import('../pages/transport/TransportMobile.vue'), meta: { title: 'Transport_MobileBoard', permission: 'transport_mobile_board', bare: true } },
            { path: 'transport/suppliers', name: 'transport-suppliers', component: () => import('../pages/transport/TransportSuppliers.vue'), meta: { title: 'Transport_Suppliers', permission: 'transport_payables' } },
            { path: 'transport/payables', name: 'transport-payables', component: () => import('../pages/transport/TransportPayables.vue'), meta: { title: 'Transport_Payables', permission: 'transport_payables' } },
            { path: 'transport/fuel', name: 'transport-fuel', component: () => import('../pages/transport/TransportFuel.vue'), meta: { title: 'Transport_FuelRepsol', permission: 'transport_fuel_import' } },
            { path: 'transport/jelaf', name: 'transport-jelaf', component: () => import('../pages/transport/TransportJelaf.vue'), meta: { title: 'Transport_JelafSync', permission: 'transport_aurasoft_import' } },
            { path: 'transport/schedule', name: 'transport-schedule', component: () => import('../pages/transport/TransportSchedule.vue'), meta: { title: 'Transport_Schedule', permission: 'transport_schedule' } },
            { path: 'transport/daily', name: 'transport-daily', component: () => import('../pages/transport/TransportDaily.vue'), meta: { title: 'Transport_Daily', permission: ['transport_departures_view', 'transport_departures_manage'] } },
            { path: 'transport/agency', name: 'transport-agency', component: () => import('../pages/transport/TransportAgency.vue'), meta: { title: 'Transport_MyAgency', permission: 'transport_agency_view' } },
            // Quality control: the complaints board alone, the "Control de Calidad" role's home (2026-11-18).
            { path: 'transport/outlook', name: 'transport-outlook', component: () => import('../pages/transport/TransportOutlook.vue'), meta: { title: 'Transport_Outlook', permission: ['transport_outlook', 'transport_profit'] } },
            { path: 'transport/quality', name: 'transport-quality', component: () => import('../pages/transport/TransportQuality.vue'), meta: { title: 'Transport_Quality', permission: ['forms_view', 'forms_manage'] } },
            // How the system works, for presenting it (2026-11-18): opened from Manual -> Your company.
            { path: 'transport/how-it-works', name: 'transport-how-it-works', component: () => import('../pages/transport/TransportHowItWorks.vue'), meta: { title: 'Transport_HowItWorks', permission: ['dashboard', 'transport_profit', 'transport_monitor', 'transport_agency_view', 'transport_fleet_board'] } },
            { path: 'transport/fleet-board', name: 'transport-fleet-board', component: () => import('../pages/transport/TransportFleetBoard.vue'), meta: { title: 'Transport_FleetBoard', permission: 'transport_fleet_board' } },
            { path: 'transport/monitor', name: 'transport-monitor', component: () => import('../pages/transport/TransportMonitor.vue'), meta: { title: 'Transport_Monitor', permission: 'transport_monitor' } },
            { path: 'transport/my-trip', name: 'transport-my-trip', component: () => import('../pages/transport/TransportMyTrip.vue'), meta: { title: 'Transport_MyTrip', permission: ['transport_report', 'transport_monitor'] } },
            { path: 'transport/parcels', name: 'transport-parcels', component: () => import('../pages/transport/TransportParcels.vue'), meta: { title: 'Transport_Parcels', permission: 'transport_parcels' } },
            { path: 'transport/boarding', name: 'transport-boarding', component: () => import('../pages/transport/TransportBoarding.vue'), meta: { title: 'Transport_Boarding', permission: ['transport_boarding', 'transport_supervise'] } },
            { path: 'transport/stop', name: 'transport-stop', component: () => import('../pages/transport/TransportStop.vue'), meta: { title: 'Transport_Stop', permission: 'transport_stop' } },
            { path: 'fleet/parts', name: 'fleet-parts', component: () => import('../pages/fleet/Parts.vue'), meta: { title: 'Fleet_Parts', permission: 'fleet_parts' } },
            { path: 'fleet/plan', name: 'fleet-plan', component: () => import('../pages/fleet/MaintenancePlan.vue'), meta: { title: 'Fleet_Plan', permission: 'fleet_plan' } },
            // Call center (2026-11-17).
            // Distribución B2B (2026-11-20, Hordex)
            // IT Admin (2026-11-28, from HTD-IT).
            { path: 'itadmin/locations', name: 'itadmin-locations', component: () => import('../pages/itadmin/ItLocations.vue'), meta: { title: 'IT_Locations', permission: 'itadmin_view' } },
            { path: 'itadmin/networks', name: 'itadmin-networks', component: () => import('../pages/itadmin/ItNetworks.vue'), meta: { title: 'IT_Networks', permission: 'itadmin_view' } },
            { path: 'itadmin/scans/:id(\\d+)?', name: 'itadmin-scans', component: () => import('../pages/itadmin/ItScans.vue'), meta: { title: 'IT_Scans', permission: 'itadmin_view' } },
            { path: 'itadmin/assets/:category(firewalls|network|servers|computers|printers|phones|mobiles|devices)?', name: 'itadmin-assets', component: () => import('../pages/itadmin/ItAssets.vue'), meta: { title: 'IT_Assets', permission: 'itadmin_view' } },
            // HTD-IT lists some categories twice (Firewalls under Internet access, Phones / Mobiles under Telephony, Network devices /
            // Servers under Network & Systems): the same screen under another address, so each menu entry is its own item.
            { path: 'itadmin/internet/:category(firewalls)', name: 'itadmin-internet-assets', component: () => import('../pages/itadmin/ItAssets.vue'), meta: { title: 'IT_Assets', permission: 'itadmin_view' } },
            { path: 'itadmin/telephony/:category(phones|mobiles)', name: 'itadmin-telephony-assets', component: () => import('../pages/itadmin/ItAssets.vue'), meta: { title: 'IT_Assets', permission: 'itadmin_view' } },
            { path: 'itadmin/systems/:category(network|servers)', name: 'itadmin-systems-assets', component: () => import('../pages/itadmin/ItAssets.vue'), meta: { title: 'IT_Assets', permission: 'itadmin_view' } },
            // HTD-IT's "Employees" entry: HRM's Employees screen under IT Admin's own address (a menu entry is keyed by its link).
            { path: 'itadmin/employees', name: 'itadmin-employees', component: () => import('../pages/itadmin/ItEmployees.vue'), meta: { title: 'Employees', permission: 'itadmin_view' } },
            // Phase 2 (2026-11-29): one screen (ItCatalog) for the list + form kinds; the gallery, the network map, home networks.
            { path: 'itadmin/providers', name: 'itadmin-providers', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_Providers', permission: 'itadmin_view', kind: 'providers' } },
            // Providers & Services tree (HTD-IT 2026-12-17).
            { path: 'itadmin/provider-summary', name: 'itadmin-provider-summary', component: () => import('../pages/itadmin/ItProviderSummary.vue'), meta: { title: 'IT_Providers', permission: 'itadmin_view' } }, // HTD-IT v317/v321 quick view (frame modal)
            { path: 'itadmin/provider-services', name: 'itadmin-provider-services', component: () => import('../pages/itadmin/ItProviderServices.vue'), meta: { title: 'IT_ProvidersServices', permission: 'itadmin_view' } },
            { path: 'itadmin/rooms', name: 'itadmin-rooms', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_Rooms', permission: 'itadmin_view', kind: 'rooms' } },
            { path: 'itadmin/isp', name: 'itadmin-isp', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_ISP', permission: 'itadmin_view', kind: 'isp' } },
            { path: 'itadmin/vpn', name: 'itadmin-vpn', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_VPN', permission: 'itadmin_view', kind: 'vpn' } },
            { path: 'itadmin/vpn-users', name: 'itadmin-vpn-users', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_VPN', permission: 'itadmin_view', kind: 'vpn-users' } },
            { path: 'itadmin/services/:area(internet|telephony|systems|building)?', name: 'itadmin-services', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_AllServices', permission: 'itadmin_view', kind: 'services' } },
            { path: 'itadmin/gallery', name: 'itadmin-gallery', component: () => import('../pages/itadmin/ItGallery.vue'), meta: { title: 'IT_Gallery', permission: 'itadmin_view' } },
            { path: 'itadmin/locations/:id(\\d+)', name: 'itadmin-location', component: () => import('../pages/itadmin/ItLocation.vue'), meta: { title: 'IT_Locations', permission: 'itadmin_view' } },
            { path: 'itadmin/employees/:id(\\d+)', name: 'itadmin-employee', component: () => import('../pages/itadmin/ItEmployee.vue'), meta: { title: 'Employees', permission: 'itadmin_view' } },
            { path: 'itadmin/floor-maps', name: 'itadmin-floor-maps', component: () => import('../pages/itadmin/ItFloorMap.vue'), meta: { title: 'FloorMap', permission: 'itadmin_view' } },
            { path: 'itadmin/locations/:id(\\d+)/scan', name: 'itadmin-location-scan', component: () => import('../pages/itadmin/ItLocationScan.vue'), meta: { title: 'IT_Scans', permission: 'itadmin_view' } },
            { path: 'itadmin/wifi', name: 'itadmin-wifi', component: () => import('../pages/itadmin/ItWifi.vue'), meta: { title: 'WIFI', permission: 'itadmin_view' } },
            { path: 'itadmin/network-map',name: 'itadmin-network-map', component: () => import('../pages/itadmin/ItNetworkMap.vue'), meta: { title: 'IT_NetworkMap', permission: 'itadmin_view' } },
            { path: 'itadmin/home-networks', name: 'itadmin-home-networks', component: () => import('../pages/itadmin/ItHomeNetworks.vue'), meta: { title: 'IT_HomeNetworks', permission: 'itadmin_view' } },
            // The Home office form as HTD-IT (2026-12-13): opened in the frame modal from Home Networks.
            { path: 'itadmin/home-offices/:id(\\d+|new)', name: 'itadmin-home-office', component: () => import('../pages/itadmin/ItHomeOffice.vue'), meta: { title: 'IT_HomeNetworks', permission: 'itadmin_view' } },
            // Phase 3 (2026-11-29): licenses, purchases (ItCatalog) and the passwords vault.
            { path: 'itadmin/licenses', name: 'itadmin-licenses', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_Licenses', permission: 'itadmin_view', kind: 'licenses' } },
            { path: 'itadmin/purchases', name: 'itadmin-purchases', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_Purchases', permission: 'itadmin_view', kind: 'purchases' } },
            { path: 'itadmin/passwords', name: 'itadmin-passwords', component: () => import('../pages/itadmin/ItVault.vue'), meta: { title: 'IT_Passwords', permission: 'itadmin_passwords' } },
            // Phase 4 (2026-11-29): IT Dashboard, Knowledge Base, Applications.
            { path: 'itadmin/dashboard', name: 'itadmin-dashboard', component: () => import('../pages/itadmin/ItDashboard.vue'), meta: { title: 'IT_Dashboard', permission: 'itadmin_view' } },
            { path: 'itadmin/droplists', name: 'itadmin-droplists', component: () => import('../pages/itadmin/ItDroplists.vue'), meta: { title: 'IT_Droplists', permission: 'itadmin_lists' } },
            { path: 'itadmin/knowledge-base', name: 'itadmin-kb', component: () => import('../pages/itadmin/ItKb.vue'), meta: { title: 'IT_KnowledgeBase', permission: 'itadmin_view' } },
            { path: 'itadmin/applications', name: 'itadmin-applications', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_Applications', permission: 'itadmin_view', kind: 'applications' } },
            // 2026-12-12: HTD-IT screens still being migrated (IP Address, Nagios alerts, Providers Multi-Location) open the
            // "coming" page until each one is built.
            { path: 'itadmin/ip-addresses', name: 'itadmin-ip-addresses', component: () => import('../pages/itadmin/ItIpAddresses.vue'), meta: { title: 'IT_IpAddress', permission: 'itadmin_view' } },
            { path: 'itadmin/monitoring', name: 'itadmin-monitoring', component: () => import('../pages/itadmin/ItMonitoring.vue'), meta: { title: 'IT_Monitoring', permission: 'itadmin_view' } },
            // 2026-12-29 (HTD-IT v349 / v356): one host's checks, alerts and check log (frame modal); the Phone Directory.
            { path: 'itadmin/monitoring/host', name: 'itadmin-monitoring-host', component: () => import('../pages/itadmin/ItMonHost.vue'), meta: { title: 'IT_Monitoring', permission: 'itadmin_view' } },
            { path: 'itadmin/phone-directory', name: 'itadmin-phone-directory', component: () => import('../pages/itadmin/ItPhoneDirectory.vue'), meta: { title: 'IT_PhoneDirectory', permission: 'itadmin_view' } },
            { path: 'itadmin/providers-multi', name: 'itadmin-providers-multi', component: () => import('../pages/itadmin/ItCatalog.vue'), meta: { title: 'IT_ProvidersMulti', permission: 'itadmin_view', kind: 'providers', multi: true } },
            { path: 'itadmin/soon/:key', name: 'itadmin-soon', component: () => import('../pages/itadmin/ItSoon.vue'), meta: { title: 'IT_Admin', permission: 'itadmin_view' } },
            { path: 'b2b/dashboard', name: 'b2b-dashboard', component: () => import('../pages/b2b/B2bDashboard.vue'), meta: { title: 'B2B_Board', permission: 'b2b_view' } },
            { path: 'b2b/guides', name: 'b2b-guides', component: () => import('../pages/b2b/B2bGuides.vue'), meta: { title: 'B2B_Menu_Guides', permission: ['b2b_guides', 'b2b_invoice'] } },
            { path: 'b2b/collections', name: 'b2b-collections', component: () => import('../pages/b2b/B2bCollections.vue'), meta: { title: 'B2B_Menu_Collections', permission: 'b2b_collections' } },
            { path: 'b2b/kardex', name: 'b2b-kardex', component: () => import('../pages/b2b/B2bKardex.vue'), meta: { title: 'B2B_Kardex', permission: 'b2b_view' } },
            { path: 'b2b/purchases', name: 'b2b-purchases', component: () => import('../pages/b2b/B2bPurchases.vue'), meta: { title: 'Facturas de Proveedores', permission: 'b2b_view' } },
            { path: 'b2b/receipts', name: 'b2b-receipts', component: () => import('../pages/b2b/B2bReceipts.vue'), meta: { title: 'Compras', permission: 'b2b_view' } },
            { path: 'b2b/invoices', name: 'b2b-invoices', component: () => import('../pages/b2b/B2bInvoices.vue'), meta: { title: 'Facturas', permission: ['b2b_invoice', 'b2b_collections'] } },
            { path: 'b2b/products', name: 'b2b-products', component: () => import('../pages/b2b/B2bMasters.vue'), props: { type: 'products' }, meta: { title: 'Productos', permission: 'b2b_view' } },
            { path: 'b2b/providers', name: 'b2b-providers', component: () => import('../pages/b2b/B2bMasters.vue'), props: { type: 'providers' }, meta: { title: 'Proveedores', permission: 'b2b_view' } },
            { path: 'b2b/clients', name: 'b2b-clients', component: () => import('../pages/b2b/B2bMasters.vue'), props: { type: 'clients' }, meta: { title: 'Clientes', permission: 'b2b_view' } },
            { path: 'b2b/reports', name: 'b2b-reports', component: () => import('../pages/b2b/B2bReports.vue'), meta: { title: 'B2B_Reports', permission: 'b2b_view' } },
            { path: 'b2b/setup', name: 'b2b-setup', component: () => import('../pages/b2b/B2bSetup.vue'), meta: { title: 'B2B_Menu_Setup', permission: 'b2b_setup' } },
            { path: 'callcenter/dashboard', name: 'cc-dashboard', component: () => import('../pages/callcenter/CcDashboard.vue'), meta: { title: 'CC_Dashboard', permission: 'callcenter_dashboard' } },
            { path: 'callcenter/work', name: 'cc-work', component: () => import('../pages/callcenter/CcWork.vue'), meta: { title: 'CC_Work', permission: 'callcenter_work' } },
            { path: 'callcenter/campaigns', name: 'cc-campaigns', component: () => import('../pages/callcenter/CcCampaigns.vue'), meta: { title: 'CC_Campaigns', permission: 'callcenter_campaigns' } },
            { path: 'callcenter/leads', name: 'cc-leads', component: () => import('../pages/callcenter/CcLeads.vue'), meta: { title: 'CC_Leads', permission: 'callcenter_leads' } },
            { path: 'callcenter/calls', name: 'cc-calls', component: () => import('../pages/callcenter/CcCalls.vue'), meta: { title: 'CC_Calls', permission: 'callcenter_calls' } },
            { path: 'callcenter/shifts', name: 'cc-shifts', component: () => import('../pages/callcenter/CcShifts.vue'), meta: { title: 'CC_Shifts', permission: 'callcenter_shifts' } },
            { path: 'callcenter/quality', name: 'cc-quality', component: () => import('../pages/callcenter/CcQuality.vue'), meta: { title: 'CC_Quality', permission: 'callcenter_quality' } },
            { path: 'callcenter/billing', name: 'cc-billing', component: () => import('../pages/callcenter/CcBilling.vue'), meta: { title: 'CC_Billing', permission: 'callcenter_billing' } },
            { path: 'callcenter/telephony', name: 'cc-telephony', component: () => import('../pages/callcenter/CcTelephony.vue'), meta: { title: 'CC_Telephony', permission: 'callcenter_telephony' } },
            { path: 'transport/tolls', name: 'transport-tolls', component: () => import('../pages/transport/TransportTolls.vue'), meta: { title: 'Transport_Tolls', permission: 'transport_tolls' } },
            // Hospital Management. `create` is declared before the :id routes
            // so it is never read as a record id.
            { path: 'hospital/dashboard', name: 'hospital-dashboard', component: HospitalDashboard, meta: { title: 'Hospital Dashboard', permission: 'hms_dashboard' } },
            { path: 'hospital/patients', name: 'hospital-patients', component: HospitalPatients, meta: { title: 'Patients', permission: 'hms_patients_view' } },
            { path: 'hospital/patients/create', name: 'hospital-patient-create', component: PatientForm, meta: { title: 'Register Patient', permission: 'hms_patients_add' } },
            { path: 'hospital/patients/:id(\\d+)/edit', name: 'hospital-patient-edit', component: PatientForm, meta: { title: 'Edit Patient', permission: 'hms_patients_edit' } },
            { path: 'hospital/patients/:id(\\d+)', name: 'hospital-patient', component: PatientDetails, meta: { title: 'Patient Record', permission: 'hms_patients_view' } },
            { path: 'hospital/doctors', name: 'hospital-doctors', component: HospitalDoctors, meta: { title: 'Doctors', permission: 'hms_doctors' } },
            { path: 'hospital/departments', name: 'hospital-departments', component: HospitalDepartments, meta: { title: 'Hospital Departments', permission: 'hms_departments' } },
            { path: 'hospital/appointments', name: 'hospital-appointments', component: HospitalAppointments, meta: { title: 'Appointments', permission: 'hms_appointments' } },
            { path: 'hospital/visits', name: 'hospital-visits', component: HospitalVisits, meta: { title: 'Consultations', permission: 'hms_visits' } },
            { path: 'hospital/visits/create', name: 'hospital-visit-create', component: HospitalVisitForm, meta: { title: 'New Consultation', permission: 'hms_visits' } },
            { path: 'hospital/visits/:id(\\d+)/edit', name: 'hospital-visit-edit', component: HospitalVisitForm, meta: { title: 'Edit Consultation', permission: 'hms_visits' } },
            { path: 'hospital/wards', name: 'hospital-wards', component: HospitalWards, meta: { title: 'Wards & Beds', permission: 'hms_wards' } },
            { path: 'hospital/admissions', name: 'hospital-admissions', component: HospitalAdmissions, meta: { title: 'Admissions', permission: 'hms_admissions' } },
            { path: 'hospital/lab-tests', name: 'hospital-lab-tests', component: HospitalLabTests, meta: { title: 'Lab Test Catalogue', permission: 'hms_lab' } },
            { path: 'hospital/lab-orders', name: 'hospital-lab-orders', component: HospitalLabOrders, meta: { title: 'Lab Orders', permission: 'hms_lab' } },
            { path: 'hospital/invoices', name: 'hospital-invoices', component: HospitalInvoices, meta: { title: 'Hospital Billing', permission: 'hms_billing' } },
            { path: 'hospital/reports', name: 'hospital-reports', component: HospitalReports, meta: { title: 'Hospital Reports', permission: 'hms_reports' } },
            { path: 'hospital/er', name: 'hospital-er', component: HospitalEr, meta: { title: 'Emergency Room', permission: 'hms_er' } },
            { path: 'hospital/pharmacy', name: 'hospital-pharmacy', component: HospitalPharmacy, meta: { title: 'Pharmacy', permission: ['hms_pharmacy', 'hms_pharmacy_dispense'] } },
            // Specialist clinic (2026-10-26)
            { path: 'hospital/agenda', name: 'clinic-agenda', component: ClinicAgenda, meta: { title: 'Reception and schedule', permission: 'hms_reception' } },
            { path: 'hospital/nursing', name: 'clinic-nursing', component: NursingStation, meta: { title: 'Nursing station', permission: 'hms_nursing_station' } },
            { path: 'hospital/specialist', name: 'clinic-specialist', component: SpecialistConsult, meta: { title: 'My consultation', permission: ['hms_specialist', 'hms_reception'] } },
            { path: 'hospital/clinic-reports', name: 'clinic-reports', component: ClinicReports, meta: { title: 'Clinic reports', permission: 'hms_clinic_reports' } },
            { path: 'hospital/admission-desk', name: 'hospital-desk', component: HospitalDesk, meta: { title: 'Admission desk', permission: ['hms_admission_desk', 'hms_visitors'] } },
            { path: 'hospital/my-patients', name: 'hospital-my-patients', component: HospitalMyPatients, meta: { title: 'My patients', permission: ['hms_my_patients', 'hms_shifts'] } },
            { path: 'hospital/treatments', name: 'hospital-treatments', component: HospitalTreatments, meta: { title: 'Treatments', permission: ['hms_treatments', 'hms_treatments_administer'] } },
            { path: 'hospital/surgery', name: 'hospital-surgery', component: HospitalSurgery, meta: { title: 'Operating room', permission: 'hms_surgery' } },
            { path: 'hospital/shifts', name: 'hospital-shifts', component: HospitalShifts, meta: { title: 'Staff shifts', permission: ['hms_shifts', 'hms_my_patients'] } },
            { path: 'hospital/setup', name: 'hospital-setup', component: HospitalSetup, meta: { title: 'Hospital configuration', permission: 'hms_setup' } },
            { path: 'hospital/triage', name: 'hospital-triage', component: HospitalTriage, meta: { title: 'Triage', permission: ['hms_triage'] } },
        { path: 'hospital/rounds', name: 'hospital-rounds', component: HospitalRounds, meta: { title: 'My round', permission: ['hms_my_patients', 'hms_shifts', 'hms_treatments', 'hms_admissions'] } },
        { path: 'hospital/control-tower', name: 'hospital-tower', component: HospitalTower, meta: { title: 'Control tower', permission: ['hms_wards', 'hms_admission_desk', 'hms_admissions', 'hms_setup'] } },
            // Hospital home (2026-10-25): big buttons for the forms the role can open.
            { path: 'hospital/home', name: 'hospital-home', component: HospitalHome, meta: { title: 'Hospital home', permission: [
              'hms_dashboard', 'hms_admission_desk', 'hms_visitors', 'hms_er', 'hms_my_patients', 'hms_patients_view', 'hms_appointments', 'hms_visits',
              'hms_admissions', 'hms_treatments', 'hms_treatments_administer', 'hms_surgery', 'hms_lab', 'hms_pharmacy', 'hms_pharmacy_dispense',
              'hms_billing', 'hms_wards', 'hms_shifts', 'hms_doctors', 'hms_reports', 'hms_departments', 'hms_setup',
            ] } },
            // School Management. `create` is declared before the :id routes so
            // it is never read as a record id.
            { path: 'school/dashboard', name: 'school-dashboard', component: SchoolDashboard, meta: { title: 'School Dashboard', permission: 'school_dashboard' } },
            { path: 'school/students', name: 'school-students', component: SchoolStudents, meta: { title: 'Students', permission: 'school_students_view' } },
            { path: 'school/students/create', name: 'school-student-create', component: SchoolStudentForm, meta: { title: 'Admit Student', permission: 'school_students_add' } },
            { path: 'school/students/:id(\\d+)/edit', name: 'school-student-edit', component: SchoolStudentForm, meta: { title: 'Edit Student', permission: 'school_students_edit' } },
            { path: 'school/students/:id(\\d+)', name: 'school-student', component: SchoolStudentDetails, meta: { title: 'Student Record', permission: 'school_students_view' } },
            { path: 'school/teachers', name: 'school-teachers', component: SchoolTeachers, meta: { title: 'Teachers', permission: 'school_teachers' } },
            { path: 'school/academics', name: 'school-academics', component: SchoolAcademics, meta: { title: 'Academic Setup', permission: 'school_academics' } },
            { path: 'school/enrollments', name: 'school-enrollments', component: SchoolEnrollments, meta: { title: 'Enrolment', permission: 'school_enrollment' } },
            { path: 'school/attendance', name: 'school-attendance', component: SchoolAttendance, meta: { title: 'Attendance', permission: 'school_attendance' } },
            { path: 'school/timetable', name: 'school-timetable', component: SchoolTimetable, meta: { title: 'Timetable', permission: 'school_timetable' } },
            { path: 'school/exams', name: 'school-exams', component: SchoolExams, meta: { title: 'Exams & Results', permission: 'school_exams' } },
            { path: 'school/fees', name: 'school-fees', component: SchoolFees, meta: { title: 'School Fees', permission: 'school_fees' } },
            { path: 'school/reports', name: 'school-reports', component: SchoolReports, meta: { title: 'School Reports', permission: 'school_reports' } },
            { path: 'hrm/employees', name: 'employees', component: Employees, meta: { title: 'Employees', permission: 'view_employee' } },
            { path: 'hrm/employees/create', name: 'employee-create', component: EmployeeForm, meta: { title: 'Add Employee', permission: 'add_employee' } },
            // Edit = the same tabbed page as Details (Basic information / Company / User / Production / Payments...).
            { path: 'hrm/employees/:id(\\d+)/edit', name: 'employee-edit', component: EmployeeDetails, meta: { title: 'Edit Employee', permission: 'edit_employee' } },
            { path: 'hrm/employees/:id(\\d+)/details', name: 'employee-details', component: EmployeeDetails, meta: { title: 'Employee Details', permission: 'view_employee' } },
            { path: 'hrm/attendance', name: 'attendance', component: Attendance, meta: { title: 'Attendance', permission: 'attendance' } },
            { path: 'hrm/attendance-sheet', name: 'attendance-sheet', component: AttendanceSheet, meta: { title: 'Attendance_Sheet', permission: 'attendance_sheet' } },
            { path: 'hrm/absence-calendar', name: 'absence-calendar', component: AbsenceCalendar, meta: { title: 'Absence_Calendar', permission: 'absence_calendar' } },
            { path: 'hrm/leaves', name: 'leaves', component: Leaves, meta: { title: 'Leave Requests', permission: 'leave' } },
            { path: 'hrm/leave-types', name: 'leave-types', component: LeaveTypes, meta: { title: 'Leave Types', permission: 'leave' } },
            { path: 'hrm/payrolls', name: 'payrolls', component: Payrolls, meta: { title: 'Payroll', permission: 'payroll' } },
            { path: 'marketing/dashboard', name: 'marketing-dashboard', component: MarketingDashboard, meta: { title: 'Marketing Dashboard', permission: 'marketing_dashboard' } },
            { path: 'marketing/campaigns', name: 'marketing-campaigns', component: Campaigns, meta: { title: 'Campaigns', permission: 'marketing_campaigns' } },
            { path: 'marketing/campaigns/create', name: 'marketing-campaign-create', component: CampaignForm, meta: { title: 'Create Campaign', permission: 'marketing_campaigns' } },
            { path: 'marketing/campaigns/:id/edit', name: 'marketing-campaign-edit', component: CampaignForm, meta: { title: 'Edit Campaign', permission: 'marketing_campaigns' } },
            { path: 'marketing/campaigns/:id', name: 'marketing-campaign-details', component: CampaignDetails, meta: { title: 'Campaign Details', permission: 'marketing_campaigns' } },
            { path: 'marketing/segments', name: 'marketing-segments', component: Segments, meta: { title: 'Customer Segments', permission: 'marketing_segments' } },
            { path: 'marketing/templates/:type(sms|whatsapp|email)', name: 'marketing-templates', component: MarketingTemplates, meta: { title: 'Marketing Templates', permission: 'marketing_templates' } },
            { path: 'marketing/reports', name: 'marketing-reports', component: MarketingReports, meta: { title: 'Marketing Reports', permission: 'marketing_reports' } },
            { path: 'marketing/settings', name: 'marketing-settings', component: MarketingSettings, meta: { title: 'Marketing Settings', permission: 'marketing_settings' } },
            { path: 'sales', name: 'sales', component: Sales, meta: { title: 'Sales', permission: 'Sales_view' } },
            { path: 'pos-sales', name: 'pos-sales', component: PosSales, meta: { title: 'POS Sales', permission: 'Sales_view' } },
            { path: 'sales/create', name: 'sale-create', component: SaleForm, meta: { title: 'Add Sale', permission: 'Sales_add' } },
            { path: 'sales/import', name: 'sales-import', component: ImportSales, meta: { title: 'Import Sales', permission: 'sales_import' } },
            { path: 'sales/:id(\\d+)/edit', name: 'sale-edit', component: SaleForm, meta: { title: 'Edit Sale', permission: 'Sales_edit' } },
            { path: 'sales/from-quotation/:id(\\d+)', name: 'sale-from-quotation', component: SaleForm, meta: { title: 'Create Sale', permission: 'Sales_add', mode: 'convert' } },
            { path: 'sales/:id(\\d+)', name: 'sale-details', component: SaleDetails, meta: { title: 'Sale Detail', permission: 'Sales_view' } },
            { path: 'purchases', name: 'purchases', component: Purchases, meta: { title: 'Purchases', permission: 'Purchases_view' } },
            { path: 'purchases/create', name: 'purchase-create', component: PurchaseForm, meta: { title: 'Add Purchase', permission: 'Purchases_add' } },
            { path: 'purchases/import', name: 'purchases-import', component: ImportPurchases, meta: { title: 'Import Purchases', permission: 'purchases_import' } },
            { path: 'purchases/:id(\\d+)/edit', name: 'purchase-edit', component: PurchaseForm, meta: { title: 'Edit Purchase', permission: 'Purchases_edit' } },
            { path: 'purchases/:id(\\d+)', name: 'purchase-details', component: PurchaseDetails, meta: { title: 'Purchase Detail', permission: 'Purchases_view' } },
            { path: 'quotations', name: 'quotations', component: Quotations, meta: { title: 'Quotations', permission: 'Quotations_view' } },
            { path: 'quotations/create', name: 'quotation-create', component: QuotationForm, meta: { title: 'Add Quotation', permission: 'Quotations_add' } },
            { path: 'quotations/:id(\\d+)/edit', name: 'quotation-edit', component: QuotationForm, meta: { title: 'Edit Quotation', permission: 'Quotations_edit' } },
            { path: 'quotations/:id(\\d+)', name: 'quotation-details', component: QuotationDetails, meta: { title: 'Quotation Detail', permission: 'Quotations_view' } },
            { path: 'sale-returns', name: 'sale-returns', component: SaleReturns, meta: { title: 'Sales Return', permission: 'Sale_Returns_view' } },
            { path: 'sale-returns/create/:saleId(\\d+)', name: 'sale-return-create', component: SaleReturnForm, meta: { title: 'Create Sale Return', permission: 'Sale_Returns_add' } },
            { path: 'sale-returns/:id(\\d+)/edit/:saleId(\\d+)', name: 'sale-return-edit', component: SaleReturnForm, meta: { title: 'Edit Sale Return', permission: 'Sale_Returns_edit' } },
            { path: 'sale-returns/:id(\\d+)', name: 'sale-return-details', component: SaleReturnDetails, meta: { title: 'Sale Return Detail', permission: 'Sale_Returns_view' } },
            { path: 'purchase-returns', name: 'purchase-returns', component: PurchaseReturns, meta: { title: 'Purchases Return', permission: 'Purchase_Returns_view' } },
            { path: 'purchase-returns/create/:purchaseId(\\d+)', name: 'purchase-return-create', component: PurchaseReturnForm, meta: { title: 'Create Purchase Return', permission: 'Purchase_Returns_add' } },
            { path: 'purchase-returns/:id(\\d+)/edit/:purchaseId(\\d+)', name: 'purchase-return-edit', component: PurchaseReturnForm, meta: { title: 'Edit Purchase Return', permission: 'Purchase_Returns_edit' } },
            { path: 'purchase-returns/:id(\\d+)', name: 'purchase-return-details', component: PurchaseReturnDetails, meta: { title: 'Purchase Return Detail', permission: 'Purchase_Returns_view' } },
            { path: 'adjustments', name: 'adjustments', component: Adjustments, meta: { title: 'Adjustments', permission: 'adjustment_view' } },
            { path: 'adjustments/create', name: 'adjustment-create', component: AdjustmentForm, meta: { title: 'Create Adjustment', permission: 'adjustment_add' } },
            { path: 'adjustments/:id(\\d+)/edit', name: 'adjustment-edit', component: AdjustmentForm, meta: { title: 'Edit Adjustment', permission: 'adjustment_edit' } },
            { path: 'adjustments/:id(\\d+)', name: 'adjustment-details', component: AdjustmentDetails, meta: { title: 'Adjustment Detail', permission: 'adjustment_view' } },
            { path: 'transfers', name: 'transfers', component: Transfers, meta: { title: 'Transfers', permission: 'transfer_view' } },
            { path: 'transfers/create', name: 'transfer-create', component: TransferForm, meta: { title: 'Create Transfer', permission: 'transfer_add' } },
            { path: 'transfers/:id(\\d+)/edit', name: 'transfer-edit', component: TransferForm, meta: { title: 'Edit Transfer', permission: 'transfer_edit' } },
            { path: 'transfers/:id(\\d+)', name: 'transfer-details', component: TransferDetails, meta: { title: 'Transfer Detail', permission: 'transfer_view' } },
            { path: 'products', name: 'products', component: Products, meta: { title: 'Products & Services', permission: 'products_view' } },
            { path: 'products/count-stock', name: 'count-stock', component: CountStock, meta: { title: 'Count Stock', permission: 'count_stock' } },
            { path: 'products/batches', name: 'batches', component: Batches, meta: { title: 'Batches', permission: ['view_batches', 'batch_view'] } },
            { path: 'products/import', name: 'products-import', component: ImportProducts, meta: { title: 'Import Products & Services', permission: 'product_import' } },
            { path: 'products/import-update', name: 'products-import-update', component: ImportProductsUpdate, meta: { title: 'Import Products & Services (Update Only)', permission: 'product_import' } },
            { path: 'products/opening-stock-import', name: 'opening-stock-import', component: OpeningStockImport, meta: { title: 'Opening Stock', permission: 'opening_stock_import' } },
            { path: 'products/barcode', name: 'products-barcode', component: Barcode, meta: { title: 'Print Barcode', permission: 'barcode_view' } },
            // Accounting
            { path: 'accounts', name: 'accounts', component: Accounts, meta: { title: 'Accounts', permission: 'account' } },
            { path: 'transfer-money', name: 'transfer-money', component: TransferMoney, meta: { title: 'Transfer Money', permission: 'transfer_money' } },
            { path: 'expenses', name: 'expenses', component: Expenses, meta: { title: 'Expenses', permission: 'expense_view' } },
            { path: 'expenses/create', name: 'expense-create', component: ExpenseForm, meta: { title: 'Create Expense', permission: 'expense_add' } },
            { path: 'expenses/:id(\\d+)/edit', name: 'expense-edit', component: ExpenseForm, meta: { title: 'Edit Expense', permission: 'expense_edit' } },
            { path: 'expenses/categories', name: 'expense-categories', component: ExpenseCategories, meta: { title: 'Expense Categories', permission: 'expense_view' } },
            // Damages (legacy gates edit with adjustment_edit; list/create with damage_view)
            { path: 'damages', name: 'damages', component: Damages, meta: { title: 'Damages', permission: 'damage_view' } },
            { path: 'damages/create', name: 'damage-create', component: DamageForm, meta: { title: 'Create Damage', permission: 'damage_view' } },
            { path: 'damages/:id(\\d+)/edit', name: 'damage-edit', component: DamageForm, meta: { title: 'Edit Damage', permission: 'adjustment_edit' } },
            { path: 'shipments', name: 'shipments', component: Shipments, meta: { title: 'Shipments', permission: 'shipment' } },
            { path: 'customers-without-login', name: 'customers-without-login', component: CustomersWithoutLogin, meta: { title: 'Customers without Login', permission: 'Customers_view' } },
            { path: 'customers-with-login', name: 'customers-with-login', component: CustomersWithLogin, meta: { title: 'Customers with Login', permission: 'Customers_view' } },
            { path: 'loyalty/rewards', name: 'loyalty-rewards', component: LoyaltyRewards, meta: { title: 'Loyalty Rewards', permission: 'loyalty_rewards', requiresSetting: 'customerLoyaltyEnabled' } },
            { path: 'real-time-sales-counter', name: 'real-time-sales-counter', component: RealTimeSalesCounter, meta: { title: 'Real-time Sales Counter', permission: 'real_time_sales_counter' } },
            { path: 'customer-display/setup', name: 'customer-display-setup', component: CustomerDisplaySetup, meta: { title: 'Customer Screen', permission: 'customer_display_screen_setup' } },
            { path: 'products/vehicle-fitment', name: 'vehicle-fitment', component: VehicleCatalog, meta: { title: 'Vehicle Fitment', permission: 'vehicle_fitment' } },
            { path: 'products/create', name: 'product-create', component: ProductForm, meta: { title: 'Create Product/Service', permission: 'products_add' } },
            { path: 'products/:id(\\d+)/edit', name: 'product-edit', component: ProductForm, meta: { title: 'Edit Product/Service', permission: 'products_edit' } },
            { path: 'serial-numbers', name: 'serial-numbers', component: SerialNumbers, meta: { title: 'Serial Numbers', permission: 'serial_numbers' } },
            { path: 'serial-numbers/:id(\\d+)', name: 'serial-number-details', component: SerialNumberDetails, meta: { title: 'Serial Number', permission: 'serial_numbers' } },
            { path: 'products/:id(\\d+)', name: 'product-details', component: ProductDetails, meta: { title: 'Product/Service Details', permission: 'products_view' } },
            { path: 'deposits', name: 'deposits', component: Deposits, meta: { title: 'Deposits', permission: 'deposit_view' } },
            { path: 'deposits/create', name: 'deposit-create', component: DepositForm, meta: { title: 'Create Deposit', permission: 'deposit_add' } },
            { path: 'deposits/:id/edit', name: 'deposit-edit', component: DepositForm, meta: { title: 'Edit Deposit', permission: 'deposit_edit' } },
            { path: 'deposits/categories', name: 'deposit-categories', component: DepositCategories, meta: { title: 'Deposit Categories', permission: 'deposit_view' } },
            { path: 'settings/payment-methods', name: 'payment-methods', component: PaymentMethods, meta: { title: 'Payment Methods', permission: 'payment_methods' } },
            { path: 'settings/sidebar-menu', name: 'sidebar-menu-settings', component: SidebarMenuManager, meta: { title: 'Manage Menu', permission: 'setting_system' } },
            // Rack locations now live in a tab on the Warehouses page.
            { path: 'settings/warehouse-locations', redirect: '/warehouses' },
            { path: 'settings/payment-gateway', name: 'payment-gateway', component: PaymentGateway, meta: { title: 'Payment Gateway', permission: 'payment_gateway' } },
            { path: 'settings/mail', name: 'mail-settings', component: MailSettings, meta: { title: 'Mail Settings', permission: 'mail_settings' } },
            { path: 'settings/login-devices', name: 'login-devices', component: LoginDevices, meta: { title: 'Login Devices', permission: 'login_device_management', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/paypal', name: 'paypal-settings', component: () => import('../pages/settings/PayPalSettings.vue'), meta: { title: 'PayPal', permission: 'paypal_manage' } },
            // Company logins as a page of Settings (2026-12-01): the company's IT Admin and the SuperAdmin with a company picked.
            { path: 'settings/company-logins', name: 'company-logins', component: () => import('../pages/settings/CompanyLogins.vue'), meta: { title: 'Company_Logins', permission: 'company_logins_view' } },
            { path: 'settings/network-security', name: 'network-security', component: () => import('../pages/settings/NetworkSecurity.vue'), meta: { title: 'Network security', permission: 'network_security' } },
            { path: 'settings/login-security', name: 'login-security', component: () => import('../pages/settings/LoginSecurity.vue'), meta: { title: 'Login security', permission: 'login_security' } },
            { path: 'settings/system-health', name: 'system-health', component: SystemHealth, meta: { title: 'System Health', permission: 'system_health_view', systemOnly: true } },
            // Company manuals (2026-11-01): each company's flyer and text manual -- superadmin/AdminSystem only.
            { path: 'settings/company-manuals', name: 'company-manuals', component: () => import('../pages/settings/CompanyManuals.vue'), meta: { title: 'Company manuals', permission: 'company_manuals_view', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/satellite-syncs', name: 'satellite-syncs', component: () => import('../pages/settings/SatelliteSyncs.vue'), meta: { title: 'Satellite sync', permission: 'satellite_syncs_view', superAdminOnly: true } },
            { path: 'settings/company-access-logins', name: 'company-access-logins', component: () => import('../pages/settings/CompanyAccessLogins.vue'), meta: { title: 'Logins Empresas', permission: 'company_access_logins_view', superAdminOnly: true } },
            { path: 'settings/company-status', name: 'company-status', component: () => import('../pages/settings/CompanyStatus.vue'), meta: { title: 'Company status', permission: 'company_status_view', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/roles-matrix', name: 'roles-matrix', component: () => import('../pages/settings/RolesMatrix.vue'), meta: { title: 'Roles by company', permission: 'roles_matrix_view', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/audit-log', name: 'audit-log', component: () => import('../pages/settings/AuditLog.vue'), meta: { title: 'Change history', permission: 'audit_log_view', superAdminOnly: true } },
            // Jarvis's answers as they come (2026-12-01): to read on another screen while working.
            { path: 'settings/kt-log/respuestas', name: 'kt-log-feed', component: () => import('../pages/settings/KtLogFeed.vue'), meta: { title: 'Respuestas', permission: 'kt_logs_view', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/kt-log', name: 'kt-log', component: () => import('../pages/settings/KtLog.vue'), meta: { title: 'KT-Log', permission: 'kt_logs_view', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/sms-templates', name: 'sms-templates', component: SmsTemplates, meta: { title: 'SMS Templates', permission: 'sms_templates' } },
            { path: 'settings/email-templates', name: 'email-templates', component: EmailTemplates, meta: { title: 'Email Templates', permission: 'notification_template' } },
            // Legacy route has no permission gate — keep it open the same way.
            { path: 'settings/custom-fields', name: 'custom-fields', component: CustomFields, meta: { title: 'Custom Fields' } },
            { path: 'settings/backup', name: 'backup', component: Backup, meta: { title: 'Backup', permission: 'backup', superAdminOnly: true, systemOnly: true } },
            // POS Settings is a section of Settings (2026-11-01); the page stays for a role
            // with pos_settings but without System Settings.
            { path: 'settings/pos', name: 'pos-settings', component: PosSettings, meta: { title: 'POS Settings', permission: 'pos_settings' },
              beforeEnter: () => (useAuthStore().can('setting_system') ? { path: '/settings/system', query: { tab: 'pos' } } : true) },
            // Old standalone Appearance page -- it duplicated System Settings ->
            // Integrations -> Appearance (same component); kept only as a
            // redirect so old links/bookmarks land on that tab.
            { path: 'settings/appearance', redirect: { path: '/settings/system', query: { tab: 'appearance' } } },
            // No `permission` meta -- gated inside the page itself by
            // auth.user.type === 'SuperAdmin' (and enforced server-side the
            // same way), not by the role-based permission system, since this
            // must never be delegable to a company-level Admin's role.
            { path: 'settings/login-page', name: 'login-page-settings', component: LoginPageSettings, meta: { title: 'Login Page', systemOnly: true } },
            { path: 'settings/pwa', name: 'pwa-settings', component: PwaSettings, meta: { title: 'PWA Settings', permission: 'appearance_settings' } },
            { path: 'settings/sms', name: 'sms-settings', component: SmsSettings, meta: { title: 'SMS Settings', permission: 'sms_settings' } },
            { path: 'settings/languages', name: 'languages', component: Languages, meta: { title: 'Languages', permission: 'translations_settings' } },
            { path: 'settings/translations/:locale', name: 'translations-view', component: TranslationsView, meta: { title: 'Translations', permission: 'translations_settings' } },
            { path: 'settings/webhooks', name: 'webhooks', component: Webhooks, meta: { title: 'Webhooks', permission: 'webhooks_view' } },
            // POS Receipt is a tab of POS Settings now; old links land on it.
            { path: 'settings/pos-receipt', redirect: { path: '/settings/pos', query: { tab: 'receipt' } } },
            { path: 'settings/modules', name: 'module-settings', component: ModuleSettings, meta: { title: 'Module Settings', permission: 'module_settings' } },
            { path: 'settings/business-modules', name: 'business-modules', component: Modules, meta: { title: 'Modules', permission: ['business_modules', 'setting_system'], superAdminOnly: true } },
            { path: 'settings/update', name: 'update-settings', component: UpdateSettings, meta: { title: 'Update Settings', permission: 'update_settings', superAdminOnly: true, systemOnly: true } },
            { path: 'settings/system', name: 'system-settings', component: SystemSettings, meta: { title: 'System Settings', permission: 'setting_system' } },
            { path: 'settings/quickbooks', name: 'quickbooks-sync', component: QuickBooksSync, meta: { title: 'QuickBooks Sync', permission: 'quickbooks_settings' } },
            { path: 'settings/zatca', name: 'zatca-settings', component: ZatcaSettings, meta: { title: 'ZATCA E-Invoicing', permission: 'zatca_settings', superAdminOnly: true } },
            { path: 'woocommerce', name: 'woocommerce-settings', component: WooCommerceSettings, meta: { title: 'WooCommerce', permission: 'woocommerce_settings' } },
            // Integrations platform — hub is visible with ANY connector permission.
            { path: 'integrations', name: 'integrations-hub', component: IntegrationsHub, meta: { title: 'Integrations', permission: ['woocommerce_settings', 'shopify_stores', 'shopify_sync', 'shopify_logs', 'salla_settings', 'prestashop_settings', 'jumia_settings', 'quickbooks_settings', 'xero_settings', 'google_sheets_settings', 'mailchimp_settings', 'slack_settings', 'telegram_settings', 'webhooks_view'] } },
            { path: 'integrations/slack', name: 'slack-settings', component: SlackSettings, meta: { title: 'Slack', permission: 'slack_settings' } },
            { path: 'integrations/telegram', name: 'telegram-settings', component: TelegramSettings, meta: { title: 'Telegram', permission: 'telegram_settings' } },
            { path: 'integrations/salla', name: 'salla-settings', component: SallaSettings, meta: { title: 'Salla', permission: 'salla_settings' } },
            { path: 'integrations/xero', name: 'xero-settings', component: XeroSettings, meta: { title: 'Xero', permission: 'xero_settings' } },
            { path: 'integrations/prestashop', name: 'prestashop-settings', component: PrestashopSettings, meta: { title: 'PrestaShop', permission: 'prestashop_settings' } },
            { path: 'integrations/google-sheets', name: 'google-sheets-settings', component: GoogleSheetsSettings, meta: { title: 'Google Sheets', permission: 'google_sheets_settings' } },
            { path: 'integrations/mailchimp', name: 'mailchimp-settings', component: MailchimpSettings, meta: { title: 'Mailchimp', permission: 'mailchimp_settings' } },
            { path: 'integrations/jumia', name: 'jumia-settings', component: JumiaSettings, meta: { title: 'Jumia', permission: 'jumia_settings' } },
            { path: ':pathMatch(.*)*', name: 'not-found', component: NotFound, meta: { title: 'Not found' } },
        ],
    },
];

const router = createRouter({
    // Served under /next/ by Laravel (catch-all route before the SPA wildcard).
    history: createWebHistory('/next/'),
    routes,
});

// Back / Forward detection for lists that restore their filters (useListState).
installNavKind(router);

router.beforeEach(async (to, from) => {
    // IT Admin's frame modal (2026-12-12): a page shown inside the modal keeps embed=1 on every link it follows.
    if (from.query?.embed === '1' && to.query?.embed !== '1') {
        return { ...to, query: { ...to.query, embed: '1' } };
    }
    progressStart();
    if (to.meta.title) setPageTitle(to.meta.title);
    if (to.meta.skipAuth) return true;

    const auth = useAuthStore();
    await auth.load();
    // Home / the dashboard (also right after login): the role's home page
    // (Roles -> "Home page", e.g. Daily Tasks for field staff); without one and
    // without the dashboard permission, the first page the role may open --
    // never "Page not available". Checked before the permission gate below.
    if (to.name === 'dashboard') {
        // On a phone, a role with the phone board opens it instead (2026-12-01, Julio); ?full=1 = the full dashboard.
        // Not the SuperAdmin (2026-12-14): it holds every permission, so it would always land on Turismo's board.
        if (!to.query.full && auth.user?.type !== 'SuperAdmin' && window.matchMedia?.('(max-width: 768px)').matches && auth.can('transport_mobile_board')) {
            return '/transport/movil';
        }
        const roleHome = auth.user?.role_home;
        if (roleHome && roleHome !== '/dashboard') return roleHome;
        if (!auth.can('dashboard')) {
            // Staff without a home page (role Employee): the intranet, not their own file (2026-11-03).
            if (auth.can('intranet_view') && auth.moduleEnabled('intranet')) return '/intranet';
            const first = pageOptions(auth)[0];
            if (first) return first.path;
        }
    }
    // `permission` may be a single key or a list of acceptable ones — some
    // pages are reachable under either of two permissions (e.g. batches under
    // view_batches OR batch_view), matching the sidebar gate and the backend.
    if (to.meta.permission) {
        const perms = Array.isArray(to.meta.permission) ? to.meta.permission : [to.meta.permission];
        if (!perms.some(p => auth.can(p))) {
            return { name: 'not-found' };
        }
    }
    // Install-level admin tooling (Modules, Upgrade, ZATCA, Backup, Login
    // Device Management) -- never delegable to a company-level Admin's role
    // even if their role happens to carry the permission above; matches the
    // sidebar's superAdminOnly gate and the same abort_unless(...) check
    // enforced server-side.
    if (to.meta.superAdminOnly && auth.user?.type !== 'SuperAdmin') {
        return { name: 'not-found' };
    }
    // A page inside a menu item marked "Solo SuperAdmin" in Manage Menu (2026-11-23): refused by URL too.
    if (auth.user?.type !== 'SuperAdmin' && auth.user?.superadmin_only_menu?.length
        && superAdminOnlyPaths(auth.user.superadmin_only_menu).has(to.path)) {
        return { name: 'not-found' };
    }
    // Global pages (user's rule, 2026-10-21): only "superadmin/AdminSystem" --
    // the SuperAdmin with AdminSystem (999) picked in the company switcher.
    // With another company picked the SuperAdmin acts only on that company.
    // A global page opened directly (new browser, nothing picked yet): the company
    // switcher picks the SuperAdmin's own company on load -- wait for it, or the
    // check below ran on "none" and answered "Page not available" (2026-10-26).
    if (to.meta.systemOnly && auth.user?.type === 'SuperAdmin' && !getActingCompanyId()) {
        await useCompanyStore().load();
    }
    if (to.meta.systemOnly && (auth.user?.type !== 'SuperAdmin' || Number(getActingCompanyId()) !== 999)) {
        return { name: 'not-found' };
    }
    // Pages of a module the admin switched off (Settings → Modules) are
    // unreachable even by direct URL, mirroring the sidebar filter.
    const moduleKey = moduleKeyForPath(to.path);
    if (moduleKey && !auth.moduleEnabled(moduleKey)) {
        return { name: 'not-found' };
    }
    // Pages tied to a per-company setting (meta.requiresSetting names an
    // auth-store boolean getter, e.g. customerLoyaltyEnabled) -- same
    // treatment as a disabled module, mirroring the sidebar filter.
    if (to.meta.requiresSetting && auth[to.meta.requiresSetting] === false) {
        return { name: 'not-found' };
    }
    // Start page (Defaults -> Users -> customized by each user): the first
    // landing on the dashboard after sign-in opens the user's chosen form.
    // (Only the first page of the session: a direct link elsewhere uses it up.)
    if (!startPageOpened()) {
        markStartPageOpened();
        const form = to.name === 'dashboard' ? autoOpenPath(auth) : null;
        if (form) return form;
    }
    return true;
});

// Covers both the guard and the lazy chunk load (afterEach fires only once the
// chunk resolved). onError catches failed chunks/guards so the bar never hangs.
router.afterEach((to, from, failure) => {
    progressDone();
    // "Last used" shortcuts: count visits to menu pages.
    if (!failure) recordVisit(useAuthStore(), to.path);
});
router.onError((error, to) => {
    progressDone();
    // Stale-deploy recovery: after a rebuild the old hashed chunks are deleted,
    // so navigating to a not-yet-visited section 404s on its dynamic import.
    // Reload the browser AT THE TARGET route — reloading in place (the
    // vite:preloadError fallback in main.js) looked like "navigation is stuck":
    // the page refreshed but stayed on the section the user was leaving.
    const msg = String((error && error.message) || '');
    if (/Failed to fetch dynamically imported module|error loading dynamically imported module|Importing a module script failed|ChunkLoadError/i.test(msg)) {
        if (sessionStorage.getItem('murano-chunk-reload') === '1') return;
        sessionStorage.setItem('murano-chunk-reload', '1');
        window.__muranoChunkRedirect = true;
        try {
            window.location.assign(router.resolve(to && to.fullPath ? to.fullPath : '/').href);
        } catch (e) {
            window.location.reload();
        }
    }
});

export default router;

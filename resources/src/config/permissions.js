/**
 * Permission catalogue — every group/checkbox from the legacy
 * Create_permission.vue template (extracted, not hand-written), so the Vue 3
 * role editor offers exactly the same 239 permissions in the same order.
 * l = i18n key, f = fallback label used when the key is missing.
 */
export const PERMISSION_GROUPS = [
    {
        "label": "dashboard",
        "items": [
            {
                "v": "dashboard",
                "l": "dashboard"
            },
            {
                "v": "sales_3d_dashboard",
                "l": "sales_3d_dashboard"
            }
        ]
    },
    {
        "label": "UserManagement",
        "items": [
            {
                "v": "users_view",
                "l": "View"
            },
            {
                "v": "users_add",
                "l": "Add"
            },
            {
                "v": "users_edit",
                "l": "Edit"
            },
            {
                "v": "users_delete",
                "l": "Del"
            },
            {
                "v": "company_logins_view",
                "l": "Company_logins_view",
                "f": "Header list of the company's logins (role, access, standard password)"
            }
        ]
    },
    {
        "label": "UserPermissions",
        "items": [
            {
                "v": "permissions_view",
                "l": "View"
            },
            {
                "v": "permissions_add",
                "l": "Add"
            },
            {
                "v": "permissions_edit",
                "l": "Edit"
            },
            {
                "v": "permissions_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "Products",
        "items": [
            {
                "v": "products_view",
                "l": "View"
            },
            {
                "v": "products_add",
                "l": "Add"
            },
            {
                "v": "products_edit",
                "l": "Edit"
            },
            {
                "v": "products_delete",
                "l": "Del"
            },
            {
                "v": "vehicle_fitment",
                "l": "Vehicle Fitment",
                "f": "Vehicle Fitment catalog (makes / models)"
            },
            {
                "v": "barcode_view",
                "l": "Barcode"
            },
            {
                "v": "product_import",
                "l": "import_products"
            },
            {
                "v": "category",
                "l": "Categories"
            },
            {
                "v": "subcategory",
                "l": "SubCategory"
            },
            {
                "v": "brand",
                "l": "Brand"
            },
            {
                "v": "unit",
                "l": "Units"
            },
            {
                "v": "count_stock",
                "l": "count_stock",
                "f": "Count Stock"
            },
            {
                "v": "subscription_product",
                "l": "subscription_product",
                "f": "Subscription Product"
            },
            {
                "v": "opening_stock_import",
                "l": "opening_stock_import",
                "f": "Opening Stock Import"
            },
            {
                "v": "serial_numbers",
                "l": "Serial_Numbers"
            },
            {
                "v": "size_guides",
                "l": "Size_Guides"
            },
            {
                "v": "batch_view",
                "l": "batch_view",
                "f": "View Batches"
            },
            {
                "v": "batch_manage",
                "l": "batch_manage",
                "f": "Manage Batches"
            },
            {
                "v": "batch_writeoff",
                "l": "batch_writeoff",
                "f": "Write-Off Batches"
            },
            {
                "v": "batch_force_override",
                "l": "batch_force_override",
                "f": "Override Expiry Block"
            },
            {
                "v": "expiry_report",
                "l": "expiry_report",
                "f": "Expiry Report"
            },
            {
                "v": "Batch_Register_Report",
                "l": "Batch_Register_Report",
                "f": "Batch Register Report"
            }
        ]
    },
    {
        "label": "StockAdjustement",
        "items": [
            {
                "v": "adjustment_view",
                "l": "View"
            },
            {
                "v": "adjustment_add",
                "l": "Add"
            },
            {
                "v": "adjustment_edit",
                "l": "Edit"
            },
            {
                "v": "adjustment_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "Damages",
        "raw": true,
        "items": [
            {
                "v": "damage_view",
                "l": "damage_view",
                "f": "Damages"
            }
        ]
    },
    {
        "label": "StockTransfers",
        "items": [
            {
                "v": "transfer_view",
                "l": "View"
            },
            {
                "v": "transfer_add",
                "l": "Add"
            },
            {
                "v": "transfer_edit",
                "l": "Edit"
            },
            {
                "v": "transfer_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "Accounting",
        "items": [
            {
                "v": "accounting_dashboard",
                "l": "accounting_dashboard",
                "f": "Accounting dashboard"
            },
            {
                "v": "chart_of_accounts",
                "l": "chart_of_accounts",
                "f": "Chart of accounts"
            },
            {
                "v": "journal_entries",
                "l": "journal_entries",
                "f": "journal entries"
            },
            {
                "v": "trial_balance",
                "l": "trial_balance",
                "f": "Trial balance"
            },
            {
                "v": "accounting_profit_loss",
                "l": "accounting_profit_loss",
                "f": "Accounting profit & loss"
            },
            {
                "v": "balance_sheet",
                "l": "balance_sheet",
                "f": "Balance sheet"
            },
            {
                "v": "accounting_tax_report",
                "l": "accounting_tax_report",
                "f": "Accounting tax report"
            },
            {
                "v": "account",
                "l": "List_accounts"
            },
            {
                "v": "transfer_money",
                "l": "transfer_money",
                "f": "Transfer money"
            },
            {
                "v": "expense_view",
                "l": "expense_view"
            },
            {
                "v": "expense_add",
                "l": "expense_add"
            },
            {
                "v": "expense_edit",
                "l": "expense_edit"
            },
            {
                "v": "expense_delete",
                "l": "expense_delete"
            },
            {
                "v": "deposit_view",
                "l": "deposit_view"
            },
            {
                "v": "deposit_add",
                "l": "deposit_add"
            },
            {
                "v": "deposit_edit",
                "l": "deposit_edit"
            },
            {
                "v": "deposit_delete",
                "l": "deposit_delete"
            }
        ]
    },
    {
        "label": "Asset Management",
        "raw": true,
        "items": [
            {
                "v": "assets",
                "l": "Assets"
            },
            {
                "v": "asset_assignments",
                "l": "Assignments",
                "f": "Assignments"
            },
            {
                "v": "asset_maintenance",
                "l": "Maintenance",
                "f": "Maintenance"
            },
            {
                "v": "asset_transfers",
                "l": "Transfers",
                "f": "Transfers"
            },
            {
                "v": "asset_reports",
                "l": "Reports",
                "f": "Asset reports"
            }
        ]
    },
    {
        "label": "Service_Maintenance",
        "items": [
            {
                "v": "service_jobs",
                "l": "Service_Maintenance"
            },
            {
                "v": "daily_tasks",
                "l": "Daily_Tasks"
            },
            {
                "v": "daily_tasks_all",
                "l": "Daily_Tasks_All"
            },
            {
                "v": "daily_tasks_assign",
                "l": "Daily_Tasks_Assign"
            }
        ]
    },
    {
        "label": "Sales",
        "items": [
            {
                "v": "Sales_view",
                "l": "View"
            },
            {
                "v": "Sales_add",
                "l": "Add"
            },
            {
                "v": "sales_import",
                "l": "Import_Sales"
            },
            {
                "v": "Sales_edit",
                "l": "Edit"
            },
            {
                "v": "Sales_delete",
                "l": "Del"
            },
            {
                "v": "Pos_view",
                "l": "pointofsales"
            },
            {
                "v": "register_open_close",
                "l": "Register_Open_Close"
            },
            {
                "v": "promotion",
                "l": "Promotions",
                "f": "Promotions"
            },
            {
                "v": "real_time_sales_counter",
                "l": "Real_time_Sales_Counter",
                "f": "Real-time Sales Counter"
            },
            {
                "v": "kitchen_display_view",
                "l": "KitchenDisplay",
                "f": "Kitchen Display"
            },
            {
                "v": "kitchen_display_manage",
                "l": "KitchenDisplay",
                "f": "Kitchen Display",
                "l2": "Manage",
                "f2": "Manage",
                "sep": " - "
            },
            {
                "v": "customer_display_screen_setup",
                "l": "customer_display_screen_setup",
                "f": "customer display screen setup"
            },
            {
                "v": "shipment",
                "l": "Shipments"
            },
            {
                "v": "edit_product_sale",
                "l": "Change_product_details"
            },
            {
                "v": "edit_tax_discount_shipping_sale",
                "l": "edit_tax_and_discount_and_shipping"
            },
            {
                "v": "edit_completed_paid_sale",
                "l": "edit_completed_paid_sale",
                "f": "Edit Completed & Paid Invoices"
            }
        ]
    },
    {
        "label": "Commissions",
        "items": [
            {
                "v": "commissions_view",
                "l": "View"
            },
            {
                "v": "commissions_add",
                "l": "Add"
            },
            {
                "v": "commissions_edit",
                "l": "Edit"
            },
            {
                "v": "commissions_delete",
                "l": "Del"
            },
            {
                "v": "webhooks_view",
                "l": "View"
            },
            {
                "v": "webhooks_add",
                "l": "Add"
            },
            {
                "v": "webhooks_edit",
                "l": "Edit"
            },
            {
                "v": "webhooks_delete",
                "l": "Del"
            },
            {
                "v": "knowledge_base_view",
                "l": "View",
                "f": "View",
                "l2": "Manage",
                "f2": "Manage",
                "sep": " / "
            }
        ]
    },
    {
        "label": "Purchases",
        "items": [
            {
                "v": "Purchases_view",
                "l": "View"
            },
            {
                "v": "Purchases_add",
                "l": "Add"
            },
            {
                "v": "purchases_import",
                "l": "Import_Purchases"
            },
            {
                "v": "Purchases_edit",
                "l": "Edit"
            },
            {
                "v": "Purchases_delete",
                "l": "Del"
            },
            {
                "v": "edit_product_purchase",
                "l": "Change_product_details"
            },
            {
                "v": "edit_tax_discount_shipping_purchase",
                "l": "edit_tax_and_discount_and_shipping"
            }
        ]
    },
    {
        "label": "Quotations",
        "items": [
            {
                "v": "Quotations_view",
                "l": "View"
            },
            {
                "v": "Quotations_add",
                "l": "Add"
            },
            {
                "v": "Quotations_edit",
                "l": "Edit"
            },
            {
                "v": "Quotations_delete",
                "l": "Del"
            },
            {
                "v": "edit_product_quotation",
                "l": "Change_product_details"
            },
            {
                "v": "edit_tax_discount_shipping_quotation",
                "l": "edit_tax_and_discount_and_shipping"
            }
        ]
    },
    {
        "label": "SalesReturn",
        "items": [
            {
                "v": "Sale_Returns_view",
                "l": "View"
            },
            {
                "v": "Sale_Returns_add",
                "l": "Add"
            },
            {
                "v": "Sale_Returns_edit",
                "l": "Edit"
            },
            {
                "v": "Sale_Returns_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "PurchasesReturn",
        "items": [
            {
                "v": "Purchase_Returns_view",
                "l": "View"
            },
            {
                "v": "Purchase_Returns_add",
                "l": "Add"
            },
            {
                "v": "Purchase_Returns_edit",
                "l": "Edit"
            },
            {
                "v": "Purchase_Returns_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "PaymentsSales",
        "items": [
            {
                "v": "payment_sales_view",
                "l": "View"
            },
            {
                "v": "payment_sales_add",
                "l": "Add"
            },
            {
                "v": "payment_sales_edit",
                "l": "Edit"
            },
            {
                "v": "payment_sales_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "PaymentsPurchases",
        "items": [
            {
                "v": "payment_purchases_view",
                "l": "View"
            },
            {
                "v": "payment_purchases_add",
                "l": "Add"
            },
            {
                "v": "payment_purchases_edit",
                "l": "Edit"
            },
            {
                "v": "payment_purchases_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "PaymentsReturns",
        "items": [
            {
                "v": "payment_returns_view",
                "l": "View"
            },
            {
                "v": "payment_returns_add",
                "l": "Add"
            },
            {
                "v": "payment_returns_edit",
                "l": "Edit"
            },
            {
                "v": "payment_returns_delete",
                "l": "Del"
            }
        ]
    },
    {
        "label": "Customers",
        "items": [
            {
                "v": "Customers_view",
                "l": "View"
            },
            {
                "v": "Customers_add",
                "l": "Add"
            },
            {
                "v": "Customers_edit",
                "l": "Edit"
            },
            {
                "v": "Customers_delete",
                "l": "Del"
            },
            {
                "v": "customers_import",
                "l": "Import_Customers"
            },
            {
                "v": "pay_due",
                "l": "pay_all_sell_due_at_a_time"
            },
            {
                "v": "pay_sale_return_due",
                "l": "pay_all_sell_return_due_at_a_time"
            }
        ]
    },
    {
        "label": "Suppliers",
        "items": [
            {
                "v": "Suppliers_view",
                "l": "View"
            },
            {
                "v": "Suppliers_add",
                "l": "Add"
            },
            {
                "v": "Suppliers_edit",
                "l": "Edit"
            },
            {
                "v": "Suppliers_delete",
                "l": "Del"
            },
            {
                "v": "Suppliers_import",
                "l": "Import_Suppliers"
            },
            {
                "v": "pay_supplier_due",
                "l": "pay_all_purchase_due_at_a_time"
            },
            {
                "v": "pay_purchase_return_due",
                "l": "pay_all_purchase_return_due_at_a_time"
            }
        ]
    },
    {
        "label": "Reports",
        "items": [
            {
                "v": "Reports_payments_Sales",
                "l": "Reports_payments_Sales"
            },
            {
                "v": "Reports_payments_Purchases",
                "l": "Reports_payments_Purchases"
            },
            {
                "v": "Reports_payments_Sale_Returns",
                "l": "Reports_payments_Sale_Return"
            },
            {
                "v": "Reports_payments_purchase_Return",
                "l": "Reports_payments_Purchase_Return"
            },
            {
                "v": "inventory_valuation",
                "l": "inventory_valuation",
                "f": "Inventory Valuation Summary"
            },
            {
                "v": "report_transactions",
                "l": "report_transactions",
                "f": "Report Transactions"
            },
            {
                "v": "cash_flow_report",
                "l": "cash_flow_report",
                "f": "Cash flow report"
            },
            {
                "v": "report_attendance_summary",
                "l": "report_attendance_summary",
                "f": "Report attendance summary"
            },
            {
                "v": "seller_report",
                "l": "seller_report",
                "f": "Seller Report"
            },
            {
                "v": "report_sales_by_category",
                "l": "report_sales_by_category",
                "f": "Sales by Category"
            },
            {
                "v": "report_sales_by_brand",
                "l": "report_sales_by_brand",
                "f": "Sales by Brand"
            },
            {
                "v": "AI_Reports",
                "l": "AI_Reports",
                "f": "AI Reports"
            },
            {
                "v": "expenses_report",
                "l": "expenses_report",
                "f": "Expenses Report"
            },
            {
                "v": "deposits_report",
                "l": "deposits_report",
                "f": "Deposits Report"
            },
            {
                "v": "Reports_sales",
                "l": "SalesReport"
            },
            {
                "v": "Reports_purchase",
                "l": "PurchasesReport"
            },
            {
                "v": "Reports_customers",
                "l": "CustomersReport"
            },
            {
                "v": "inactive_customers_report",
                "l": "inactive_customers_report",
                "f": "Inactive customers report"
            },
            {
                "v": "service_jobs_report",
                "l": "Service_Jobs_Report"
            },
            {
                "v": "checklist_completion_report",
                "l": "Checklist_Completion_Report"
            },
            {
                "v": "customer_maintenance_history_report",
                "l": "Customer_Maintenance_History_Report"
            },
            {
                "v": "Reports_suppliers",
                "l": "SuppliersReport"
            },
            {
                "v": "Reports_profit",
                "l": "ProfitandLoss"
            },
            {
                "v": "Reports_quantity_alerts",
                "l": "ProductQuantityAlerts"
            },
            {
                "v": "Warehouse_report",
                "l": "WarehouseStockChart"
            },
            {
                "v": "internal_location_report",
                "l": "Internal_Location_Report"
            },
            {
                "v": "Top_products",
                "l": "Top_Selling_Products"
            },
            {
                "v": "Top_customers",
                "l": "Top_customers"
            },
            {
                "v": "users_report",
                "l": "Users_Report"
            },
            {
                "v": "stock_report",
                "l": "stock_report"
            },
            {
                "v": "product_report",
                "l": "product_report"
            },
            {
                "v": "cash_register_report",
                "l": "cash_register_report",
                "f": "Cash Register Report"
            },
            {
                "v": "report_warranty",
                "l": "report_warranty",
                "f": "Warranty / Guarantee Report"
            },
            {
                "v": "zeroSalesProducts",
                "l": "zeroSalesProducts",
                "f": "zero Sales Products Report"
            },
            {
                "v": "Dead_Stock_Report",
                "l": "Dead_Stock_Report",
                "f": "Dead Stock Report"
            },
            {
                "v": "Stock_Aging_Report",
                "l": "Stock_Aging_Report",
                "f": "Stock Aging Report"
            },
            {
                "v": "Stock_Transfer_Report",
                "l": "Stock_Transfer_Report",
                "f": "Stock Transfer Report"
            },
            {
                "v": "Stock_Adjustment_Report",
                "l": "Stock_Adjustment_Report",
                "f": "Stock Adjustment Report"
            },
            {
                "v": "Top_Suppliers_Report",
                "l": "Top_Suppliers_Report",
                "f": "Top Suppliers Report"
            },
            {
                "v": "draft_invoices_report",
                "l": "draft_invoices_report",
                "f": "Draft Invoices Report"
            },
            {
                "v": "discount_summary_report",
                "l": "discount_summary_report",
                "f": "Discount Summary Report"
            },
            {
                "v": "tax_summary_report",
                "l": "tax_summary_report",
                "f": "Tax Summary Report"
            },
            {
                "v": "return_ratio_report",
                "l": "return_ratio_report",
                "f": "Return Ratio Report"
            },
            {
                "v": "negative_stock_report",
                "l": "negative_stock_report",
                "f": "Negative Stock Report"
            },
            {
                "v": "customer_loyalty_points_report",
                "l": "Customer_Loyalty_Points_Report"
            },
            {
                "v": "product_sales_report",
                "l": "product_sales_report"
            },
            {
                "v": "products_sold_summary",
                "l": "products_sold_summary"
            },
            {
                "v": "product_purchases_report",
                "l": "Product_purchases_report"
            },
            {
                "v": "report_error_logs",
                "l": "report_error_logs",
                "f": "Report error logs"
            },
            {
                "v": "report_device_management",
                "l": "Login_Activity_Report"
            },
            {
                "v": "analytics_report",
                "l": "analytics_report",
                "f": "Analytics Report"
            },
            {
                "v": "Stock_Inventory_Valuation",
                "l": "Stock_Inventory_Valuation",
                "f": "Stock Inventory Valuation"
            },
            {
                "v": "serial_numbers_report",
                "l": "serial_numbers_report",
                "f": "Serial Numbers Report"
            }
        ]
    },
    {
        // Own group so its checkboxes sit under HRM > Employees (the role
        // editor places a group under the first menu item that uses it).
        "label": "Employees",
        "items": [
            {
                "v": "view_employee",
                "l": "view_employee"
            },
            {
                "v": "add_employee",
                "l": "Add_Employee"
            },
            {
                "v": "edit_employee",
                "l": "edit_employee"
            },
            {
                "v": "delete_employee",
                "l": "delete_employee"
            },
            {
                "v": "employee_view_all",
                "l": "Employee_View_All",
                "f": "View all employees"
            },
            // Employee details: View / Edit per tab (App\Support\EmployeeTabs).
            // General information + Contracts (2026-12-02), the "Personal" board and the contracts (create / print / upload).
            { "v": "employee_tab_general_view", "l": "Employee_Tab_General_View", "f": "Tab General information: see" },
            { "v": "employee_tab_general_edit", "l": "Employee_Tab_General_Edit", "f": "Tab General information: edit" },
            { "v": "employee_tab_contracts_view", "l": "Employee_Tab_Contracts_View", "f": "Tab Contracts: see" },
            { "v": "employee_tab_contracts_edit", "l": "Employee_Tab_Contracts_Edit", "f": "Tab Contracts: edit" },
            { "v": "hr_contracts", "l": "Perm_Hr_Contracts", "f": "Employee contracts: create, print and upload the signed one" },
            { "v": "hr_board", "l": "Perm_Hr_Board", "f": "Dashboard: Personal (contracts, alerts, payroll)" },
            { "v": "employee_tab_basic_view", "l": "Employee_Tab_Basic_View", "f": "Tab Basic information: see" },
            { "v": "employee_tab_basic_edit", "l": "Employee_Tab_Basic_Edit", "f": "Tab Basic information: edit (incl. photo)" },
            { "v": "employee_tab_company_view", "l": "Employee_Tab_Company_View", "f": "Tab Company: see" },
            { "v": "employee_tab_company_edit", "l": "Employee_Tab_Company_Edit", "f": "Tab Company: edit" },
            { "v": "employee_tab_social_view", "l": "Employee_Tab_Social_View", "f": "Tab Social media: see" },
            { "v": "employee_tab_social_edit", "l": "Employee_Tab_Social_Edit", "f": "Tab Social media: edit" },
            { "v": "employee_tab_experiences_view", "l": "Employee_Tab_Experiences_View", "f": "Tab Experiences: see" },
            { "v": "employee_tab_experiences_edit", "l": "Employee_Tab_Experiences_Edit", "f": "Tab Experiences: add / edit / delete" },
            { "v": "employee_tab_accounts_view", "l": "Employee_Tab_Accounts_View", "f": "Tab Bank accounts: see" },
            { "v": "employee_tab_accounts_edit", "l": "Employee_Tab_Accounts_Edit", "f": "Tab Bank accounts: add / edit / delete" },
            { "v": "employee_tab_user_view", "l": "Employee_Tab_User_View", "f": "Tab User: see" },
            { "v": "employee_tab_user_edit", "l": "Employee_Tab_User_Edit", "f": "Tab User: change picture" },
            { "v": "employee_tab_assets_view", "l": "Employee_Tab_Assets_View", "f": "Tab Assets assigned: see" },
            { "v": "employee_tab_assets_edit", "l": "Employee_Tab_Assets_Edit", "f": "Tab Assets assigned: edit (reserved)" },
            { "v": "employee_tab_production_view", "l": "Employee_Tab_Production_View", "f": "Tab Production: see" },
            { "v": "employee_tab_production_edit", "l": "Employee_Tab_Production_Edit", "f": "Tab Production: edit (reserved)" },
            { "v": "employee_tab_payments_view", "l": "Employee_Tab_Payments_View", "f": "Tab Payments: see" },
            { "v": "employee_tab_payments_edit", "l": "Employee_Tab_Payments_Edit", "f": "Tab Payments: edit (reserved)" }
        ]
    },
    {
        "label": "HRM",
        "items": [
            {
                "v": "company",
                "l": "Company"
            },
            {
                "v": "department",
                "l": "department"
            },
            {
                "v": "designation",
                "l": "Designation"
            },
            {
                "v": "office_shift",
                "l": "Office_Shift"
            },
            {
                "v": "attendance",
                "l": "Attendance"
            },
            {
                "v": "attendance_self",
                "l": "Attendance_Self"
            },
            { "v": "attendance_sheet", "l": "Perm_Attendance_Sheet", "f": "Daily attendance sheet: mark everyone present / absent" },
            { "v": "absence_calendar", "l": "Perm_Absence_Calendar", "f": "Absence calendar: planned leaves, absences and holidays" },
            {
                "v": "leave",
                "l": "Leave_request"
            },
            {
                "v": "holiday",
                "l": "Holiday"
            },
            {
                "v": "payroll",
                "l": "payroll",
                "f": "Payroll"
            },
            {
                "v": "contracts",
                "l": "contracts",
                "f": "Contracts"
            },
        ]
    },
    {
        // Sales > Sales Contracts (customer contracts + recurring invoices).
        "label": "Sales Contracts",
        "items": [
            { "v": "sales_contracts_view", "l": "Sales_Contracts_View", "f": "View sales contracts" },
            { "v": "sales_contracts_add", "l": "Sales_Contracts_Add", "f": "Add sales contracts" },
            { "v": "sales_contracts_edit", "l": "Sales_Contracts_Edit", "f": "Edit sales contracts" },
            { "v": "sales_contracts_delete", "l": "Sales_Contracts_Delete", "f": "Delete sales contracts" },
            { "v": "sales_contracts_invoice", "l": "Sales_Contracts_Invoice", "f": "Generate contract invoices" }
        ]
    },
    {
        // Own group (was inside HRM): the role editor shows a group's
        // checkboxes under the first menu item using it -- inside HRM, the
        // whole HRM group landed under Booking Management > Booking List.
        "label": "Bookings",
        "items": [
            {
                "v": "bookings",
                "l": "bookings",
                "f": "Bookings"
            },
            {
                "v": "booking_other_staff",
                "l": "Booking_Other_Staff",
                "f": "Booking to other staff"
            },
            {
                "v": "trays",
                "l": "trays",
                "f": "Trays"
            }
        ]
    },
    {
        "label": "Projects Management",
        "raw": true,
        "items": [
            {
                "v": "projects",
                "l": "projects",
                "f": "Projects"
            },
            {
                "v": "tasks",
                "l": "tasks",
                "f": "Tasks"
            },
            {
                "v": "project_milestones",
                "l": "Milestones",
                "f": "Milestones"
            },
            {
                "v": "project_timesheets",
                "l": "Timesheets",
                "f": "Timesheets"
            },
            {
                "v": "project_reports",
                "l": "Reports",
                "f": "Project reports"
            }
        ]
    },
    {
        "label": "School",
        "raw": true,
        "items": [
            {
                "v": "school_dashboard",
                "l": "dashboard"
            },
            {
                "v": "school_students_view",
                "l": "View"
            },
            {
                "v": "school_students_add",
                "l": "Add"
            },
            {
                "v": "school_students_edit",
                "l": "Edit"
            },
            {
                "v": "school_students_delete",
                "l": "Del"
            },
            {
                "v": "school_teachers",
                "l": "Teachers",
                "f": "Teachers"
            },
            {
                "v": "school_academics",
                "l": "Academics",
                "f": "Academic setup"
            },
            {
                "v": "school_enrollment",
                "l": "Enrolment",
                "f": "Enrolment"
            },
            {
                "v": "school_attendance",
                "l": "Attendance",
                "f": "Attendance"
            },
            {
                "v": "school_exams",
                "l": "Exams",
                "f": "Exams & results"
            },
            {
                "v": "school_timetable",
                "l": "Timetable",
                "f": "Timetable"
            },
            {
                "v": "school_fees",
                "l": "Fees",
                "f": "Fees"
            },
            {
                "v": "school_reports",
                "l": "Reports",
                "f": "Reports"
            }
        ]
    },
    {
        "label": "Hospital (HMS)",
        "raw": true,
        "items": [
            {
                "v": "hms_dashboard",
                "l": "dashboard"
            },
            {
                "v": "hms_patients_view",
                "l": "View"
            },
            {
                "v": "hms_patients_add",
                "l": "Add"
            },
            {
                "v": "hms_patients_edit",
                "l": "Edit"
            },
            {
                "v": "hms_patients_delete",
                "l": "Del"
            },
            {
                "v": "hms_doctors",
                "l": "Doctors",
                "f": "Doctors"
            },
            {
                "v": "hms_departments",
                "l": "Departments",
                "f": "Departments"
            },
            {
                "v": "hms_appointments",
                "l": "Appointments",
                "f": "Appointments"
            },
            {
                "v": "hms_visits",
                "l": "Consultations",
                "f": "Consultations"
            },
            {
                "v": "hms_admissions",
                "l": "Admissions",
                "f": "Admissions"
            },
            {
                "v": "hms_wards",
                "l": "Wards",
                "f": "Wards & Beds"
            },
            {
                "v": "hms_lab",
                "l": "Laboratory",
                "f": "Laboratory"
            },
            {
                "v": "hms_billing",
                "l": "Billing",
                "f": "Billing"
            },
            {
                "v": "hms_reports",
                "l": "Reports",
                "f": "Reports"
            },
            {
                "v": "hms_er",
                "l": "Emergency Room",
                "f": "Emergency Room"
            },
            {
                "v": "hms_pharmacy",
                "l": "Pharmacy",
                "f": "Pharmacy"
            },
            {
                "v": "hms_pharmacy_dispense",
                "l": "Pharmacy: dispense",
                "f": "Pharmacy: dispense"
            },
            {
                "v": "hms_admission_desk",
                "l": "Admission desk",
                "f": "Admission desk"
            },
            {
                "v": "hms_triage",
                "l": "Triage",
                "f": "Triage (vital signs, weight, height, triage level, send to an ER bed)"
            },
            {
                "v": "hms_visitors",
                "l": "Visitors",
                "f": "Visitors"
            },
            {
                "v": "hms_shifts",
                "l": "Staff shifts (assign)",
                "f": "Staff shifts (assign)"
            },
            {
                "v": "hms_my_patients",
                "l": "My patients",
                "f": "My patients"
            },
            {
                "v": "hms_treatments",
                "l": "Treatments",
                "f": "Treatments"
            },
            {
                "v": "hms_treatments_administer",
                "l": "Treatments: give medication",
                "f": "Treatments: give medication"
            },
            {
                "v": "hms_surgery",
                "l": "Operating room",
                "f": "Operating room"
            },
            {
                "v": "hms_reception",
                "l": "Clinic: reception and schedule",
                "f": "Clinic: reception and schedule"
            },
            {
                "v": "hms_nursing_station",
                "l": "Clinic: nursing station",
                "f": "Clinic: nursing station"
            },
            {
                "v": "hms_specialist",
                "l": "Clinic: specialist consultation (EMR)",
                "f": "Clinic: specialist consultation (EMR)"
            },
            {
                "v": "hms_clinic_reports",
                "l": "Clinic: reports",
                "f": "Clinic: reports"
            },
            {
                "v": "hms_setup",
                "l": "Hospital configuration",
                "f": "Hospital configuration (shifts, floors, rooms, beds, map)"
            }
        ]
    },
    {
        "label": "Vehicle & Fleet",
        "raw": true,
        "items": [
            {
                "v": "fleet_vehicles_view",
                "l": "View"
            },
            {
                "v": "fleet_vehicles_add",
                "l": "Add"
            },
            {
                "v": "fleet_vehicles_edit",
                "l": "Edit"
            },
            {
                "v": "fleet_vehicles_delete",
                "l": "Del"
            },
            {
                "v": "fleet_maintenance",
                "l": "Maintenance",
                "f": "Maintenance"
            },
            {
                "v": "fleet_fuel",
                "l": "Fuel_Logs",
                "f": "Fuel Logs"
            },
            {
                "v": "fleet_assignments",
                "l": "Assignments",
                "f": "Assignments"
            },
            {
                "v": "fleet_reports",
                "l": "Reports",
                "f": "Reports"
            },
            {
                "v": "fleet_parts",
                "l": "Fleet_Parts",
                "f": "Spare parts"
            },
            {
                "v": "fleet_plan",
                "l": "Fleet_Plan",
                "f": "Maintenance plan"
            }
        ]
    },
    {
        "label": "B2B",
        "raw": true,
        "items": [
            { "v": "b2b_view", "l": "b2b_view", "f": "B2B board and the kardex history" },
            { "v": "b2b_guides", "l": "b2b_guides", "f": "Remission guides: create, cancel" },
            { "v": "b2b_invoice", "l": "b2b_invoice", "f": "Invoice one or several guides" },
            { "v": "b2b_collections", "l": "b2b_collections", "f": "Collections: deposits, detracciones, the chain's deductions" },
            { "v": "b2b_setup", "l": "b2b_setup", "f": "Carriers, reasons of transfer, concepts, payment terms" }
        ]
    },
    {
        // IT Admin (2026-11-28/29, from HTD-IT).
        "label": "IT_Admin",
        "raw": true,
        "items": [
            { "v": "itadmin_view", "l": "Perm_ITAdmin_View", "f": "See locations, networks and devices" },
            { "v": "itadmin_manage", "l": "Perm_ITAdmin_Manage", "f": "Add, edit and delete" },
            { "v": "itadmin_scan", "l": "Perm_ITAdmin_Scan", "f": "Scan networks and apply the scans" },
            { "v": "itadmin_passwords", "l": "Perm_ITAdmin_Passwords", "f": "Passwords vault: see, reveal and edit credentials" },
            { "v": "itadmin_monitor", "l": "Perm_ITAdmin_Monitor", "f": "Monitoring: acknowledge alerts, downtime, alert e-mails" },
            { "v": "itadmin_lists", "l": "Perm_ITAdmin_Lists", "f": "Droplists: edit the drop lists of the forms" },
        ]
    },
    {
        "label": "CallCenter",
        "raw": true,
        "items": [
            { "v": "callcenter_work", "l": "Perm_CC_Work", "f": "My campaign: take a campaign and call its leads" },
            { "v": "callcenter_campaigns", "l": "Perm_CC_Campaigns", "f": "Campaigns: create, filter the leads, start / pause" },
            { "v": "callcenter_leads", "l": "Perm_CC_Leads", "f": "Leads: add, edit, import" },
            { "v": "callcenter_calls", "l": "Perm_CC_Calls", "f": "Call log: every agent's calls" },
            { "v": "callcenter_shifts", "l": "Perm_CC_Shifts", "f": "Agents' shifts and attendance" },
            { "v": "callcenter_dashboard", "l": "Perm_CC_Dashboard", "f": "Floor indicators" },
            { "v": "callcenter_quality", "l": "Perm_CC_Quality", "f": "Quality: review calls" },
            { "v": "callcenter_billing", "l": "Perm_CC_Billing", "f": "Billing to the clients per campaign" },
            { "v": "callcenter_telephony", "l": "Perm_CC_Telephony", "f": "Telephone exchange settings" }
        ]
    },
    {
        "label": "Transport",
        "raw": true,
        "items": [
            {
                "v": "transport_view",
                "l": "Perm_Transport_View",
                "f": "See trips, routes and crew"
            },
            {
                "v": "transport_manage",
                "l": "Perm_Transport_Manage",
                "f": "Plan trips, routes and locations"
            },
            {
                "v": "transport_supervise",
                "l": "Perm_Transport_Supervise",
                "f": "Decide today's departures"
            },
            {
                "v": "transport_departures_view",
                "l": "Perm_Transport_Daily_View",
                "f": "Daily departures: see"
            },
            {
                "v": "transport_departures_manage",
                "l": "Perm_Transport_Daily_Manage",
                "f": "Daily departures: plan and close"
            },
            {
                "v": "transport_departures_reopen",
                "l": "Perm_Transport_Daily_Reopen",
                "f": "Daily departures: reopen a day"
            },
            {
                "v": "transport_schedule",
                "l": "Perm_Transport_Schedule",
                "f": "Bus programming: base timetable and season plans"
            },
            {
                "v": "transport_aurasoft_import",
                "l": "Perm_Transport_AuraSoft",
                "f": "Integration: upload the AuraSoft (Jelaf) production report"
            },
            {
                "v": "transport_fuel_import",
                "l": "Perm_Transport_Fuel",
                "f": "Integration: upload the Repsol fleet card report (fuel)"
            },
            {
                "v": "transport_payables",
                "l": "Perm_Transport_Payables",
                "f": "Supplier invoices: record, pay and the week's payment schedule"
            },
            {
                "v": "transport_payables_board",
                "l": "Perm_Transport_Payables_Board",
                "f": "Dashboard: Billing (supplier invoices)"
            },
            {
                "v": "transport_suppliers_board",
                "l": "Perm_Transport_Suppliers_Board",
                "f": "Dashboard: Suppliers"
            },
            {
                "v": "transport_supplier_merges",
                "l": "Perm_Transport_Supplier_Merges",
                "f": "Suppliers: see and undo the merges"
            },
            {
                "v": "transport_mobile_board",
                "l": "Perm_Transport_Mobile",
                "f": "Phone board: summary, coverage, sales, expenses, production and complaints"
            },
            {
                "v": "login_link_admin",
                "l": "Perm_Login_Link_Admin",
                "f": "Admin login may enter with a one-device WhatsApp link"
            },
            {
                "v": "transport_agency_view",
                "l": "Perm_Transport_Agency",
                "f": "My agency: summary, parcels, complaints and incidents"
            },
            {
                "v": "transport_fleet_board",
                "l": "Perm_Transport_FleetBoard",
                "f": "Fleet board: pilots' hours and alerts, control board"
            },
            {
                "v": "transport_boarding",
                "l": "Perm_Transport_Boarding",
                "f": "Board passengers"
            },
            {
                "v": "transport_stop",
                "l": "Perm_Transport_Stop",
                "f": "My stop: receive and dispatch the buses passing through the agency"
            },
            {
                "v": "transport_parcels",
                "l": "Perm_Transport_Parcels",
                "f": "Register parcels"
            },
            {
                "v": "transport_tolls",
                "l": "Perm_Transport_Tolls",
                "f": "Register tolls"
            },
            {
                "v": "transport_profit",
                "l": "Perm_Transport_Profit",
                "f": "See each trip's profit"
            },
            {
                "v": "transport_monitor",
                "l": "Transport_Monitor",
                "f": "Vehicle monitoring"
            },
            {
                "v": "transport_report",
                "l": "Transport_MyTrip",
                "f": "My trip"
            }
        ]
    },
    {
        "label": "Document Archive",
        "raw": true,
        "items": [
            {
                "v": "documents_view",
                "l": "View"
            },
            {
                "v": "documents_add",
                "l": "Add"
            },
            {
                "v": "documents_edit",
                "l": "Edit"
            },
            {
                "v": "documents_delete",
                "l": "Del"
            },
            {
                "v": "documents_share",
                "l": "Share"
            }
        ]
    },
    {
        "label": "Recruit",
        "items": [
            {
                "v": "recruit_job",
                "l": "Jobs"
            },
            {
                "v": "recruit_category",
                "l": "Job_Categories"
            },
            {
                "v": "recruit_candidate",
                "l": "Candidates"
            },
            {
                "v": "recruit_application",
                "l": "Applications"
            },
            {
                "v": "recruit_interview",
                "l": "Interviews"
            }
        ]
    },
    {
        "label": "Meeting_Management",
        "items": [
            {
                "v": "meeting",
                "l": "Meetings"
            },
            {
                "v": "meeting_attendance",
                "l": "Manage_Attendance"
            },
            {
                "v": "meeting_report",
                "l": "Reports"
            }
        ]
    },
    {
        "label": "Marketing_Management",
        "items": [
            {
                "v": "marketing_dashboard",
                "l": "Marketing_Dashboard"
            },
            {
                "v": "marketing_campaigns",
                "l": "Campaigns"
            },
            {
                "v": "marketing_segments",
                "l": "Customer_Segments"
            },
            {
                "v": "marketing_templates",
                "l": "Marketing_Templates"
            },
            {
                "v": "marketing_reports",
                "l": "Marketing_Reports"
            },
            {
                "v": "marketing_settings",
                "l": "Marketing_Settings"
            }
        ]
    },
    {
        "label": "Real_Estate",
        "items": [
            {
                "v": "realestate_properties",
                "l": "Properties"
            },
            {
                "v": "realestate_categories",
                "l": "Property_Categories"
            },
            {
                "v": "realestate_inquiries",
                "l": "Property_Inquiries"
            }
        ]
    },
    {
        "label": "Helpdesk",
        "items": [
            {
                "v": "helpdesk_view",
                "l": "Helpdesk_View",
                "f": "Work tickets"
            },
            {
                "v": "helpdesk_manage",
                "l": "Helpdesk_Manage",
                "f": "Helpdesk settings & mailbox"
            }
        ]
    },
    {
        "label": "Forms",
        "items": [
            {
                "v": "forms_view",
                "l": "Forms_View",
                "f": "See forms and their submissions"
            },
            {
                "v": "forms_manage",
                "l": "Forms_Manage",
                "f": "Build, publish and delete forms and submissions"
            },
            {
                "v": "forms_replies",
                "l": "Forms_Replies",
                "f": "Review and turn on the suggested automatic replies (without editing the form)"
            }
        ]
    },
    {
        "label": "Portfolio",
        "items": [
            {
                "v": "portfolio_manage",
                "l": "Portfolio_Manage",
                "f": "Portfolio website: works, categories, website, messages"
            }
        ]
    },
    {
        "label": "Email_Office",
        "items": [
            {
                "v": "email_office_view",
                "l": "Email_Office_View",
                "f": "Read emails (Received / Sent)"
            },
            {
                "v": "email_office_manage",
                "l": "Email_Office_Manage",
                "f": "Settings menu, rules, Check now, Confirm sale"
            }
        ]
    },
    {
        "label": "Intranet",
        "items": [
            {
                "v": "intranet_view",
                "l": "Intranet_View",
                "f": "View intranet"
            },
            {
                "v": "intranet_manage",
                "l": "Intranet_Manage",
                "f": "Manage intranet"
            }
        ]
    },
    {
        "label": "Settings",
        "items": [
            {
                "v": "setting_system",
                "l": "SystemSettings"
            },
            {
                "v": "network_security",
                "l": "Network_Security",
                "f": "Network security (allowed networks, approved computers)"
            },
            {
                "v": "login_security",
                "l": "Login_Security",
                "f": "Login security (two-step verification, sign-in alerts, locked accounts)"
            },
            {
                "v": "paypal_manage",
                "l": "PayPal_Settings",
                "f": "PayPal: account settings and PayPal payments (PayPal module)"
            },
            {
                "v": "datatable_customize",
                "l": "Customize_Columns",
                "f": "Customize Table Columns"
            },
            {
                "v": "business_modules",
                "l": "Modules"
            },
            {
                "v": "update_settings",
                "l": "update_settings"
            },
            {
                "v": "login_device_management",
                "l": "login_device_management",
                "f": "Login Device Management"
            },
            {
                "v": "loyalty_rewards",
                "l": "Loyalty_Rewards"
            },
            {
                "v": "woocommerce_settings",
                "l": "woocommerce_settings",
                "f": "Woocommerce settings"
            },
            {
                "v": "payment_methods",
                "l": "payment_methods",
                "f": "Payment methods"
            },
            {
                "v": "quickbooks_settings",
                "l": "quickbooks_settings",
                "f": "Quickbooks settings"
            },
            {
                "v": "slack_settings",
                "l": "Slack",
                "f": "Slack integration"
            },
            {
                "v": "telegram_settings",
                "l": "Telegram",
                "f": "Telegram integration"
            },
            {
                "v": "salla_settings",
                "l": "Salla",
                "f": "Salla integration"
            },
            {
                "v": "xero_settings",
                "l": "Xero",
                "f": "Xero integration"
            },
            {
                "v": "prestashop_settings",
                "l": "PrestaShop",
                "f": "PrestaShop integration"
            },
            {
                "v": "google_sheets_settings",
                "l": "Google Sheets",
                "f": "Google Sheets integration"
            },
            {
                "v": "mailchimp_settings",
                "l": "Mailchimp",
                "f": "Mailchimp integration"
            },
            {
                "v": "jumia_settings",
                "l": "Jumia",
                "f": "Jumia integration"
            },
            {
                "v": "zatca_settings",
                "l": "Zatca_E_Invoicing",
                "f": "ZATCA e-invoicing"
            },
            {
                "v": "sms_settings",
                "l": "sms_settings"
            },
            {
                "v": "notification_template",
                "l": "notification_template"
            },
            {
                "v": "sms_templates",
                "l": "sms_templates"
            },
            {
                "v": "pos_settings",
                "l": "pos_settings"
            },
            {
                "v": "payment_gateway",
                "l": "payment_gateway"
            },
            {
                "v": "mail_settings",
                "l": "mail_settings"
            },
            {
                "v": "currency",
                "l": "Currencies"
            },
            {
                "v": "multi_currency",
                "l": "Multi_Currency",
                "f": "Multi currency (change document currency)"
            },
            {
                "v": "warehouse",
                "l": "Warehouses"
            },
            {
                "v": "warehouse_locations",
                "l": "Warehouse_Locations"
            },
            {
                "v": "backup",
                "l": "Backup"
            },
            {
                "v": "system_health_view",
                "l": "System_Health"
            },
            {
                "v": "kt_logs_view",
                "l": "KT_Log",
                "f": "KT-Log (work history)"
            },
            {
                "v": "company_status_view",
                "l": "Company_Status",
                "f": "Company status (SuperAdmin)"
            },
            {
                "v": "satellite_syncs_view",
                "l": "Satellite_Syncs",
                "f": "Satellite sync (SuperAdmin)"
            },
            {
                "v": "company_access_logins_view",
                "l": "Company_Access_Logins",
                "f": "Company logins (SuperAdmin)"
            },
            {
                "v": "appearance_settings",
                "l": "appearance_settings",
                "f": "Dynamic Appearance"
            },
            {
                "v": "translations_settings",
                "l": "translations_settings",
                "f": "Translations"
            }
        ]
    },
    {
        "label": "Manufacturing (MRP)",
        "raw": true,
        "items": [
            {
                "v": "mrp_boms",
                "l": "Bills of materials",
                "f": "Bills of materials and work centres"
            },
            {
                "v": "mrp_production",
                "l": "Production orders",
                "f": "Production orders and shop floor"
            },
            {
                "v": "mrp_quality",
                "l": "Quality control",
                "f": "Quality control"
            },
            {
                "v": "mrp_planning",
                "l": "Planning",
                "f": "MRP planning"
            },
            {
                "v": "mrp_reports",
                "l": "Reports",
                "f": "Manufacturing reports"
            }
        ]
    },
    {
        "label": "Shopify",
        "raw": true,
        "items": [
            {
                "v": "shopify_stores",
                "l": "Stores",
                "f": "Shopify stores"
            },
            {
                "v": "shopify_sync",
                "l": "Run syncs",
                "f": "Run syncs"
            },
            {
                "v": "shopify_logs",
                "l": "Logs",
                "f": "Shopify logs"
            }
        ]
    },
    {
        "label": "Online Store",
        "raw": true,
        "items": [
            {
                "v": "Store_settings_view",
                "l": "Store_settings_view",
                "f": "Store Settings"
            },
            {
                "v": "website_content",
                "l": "website_content",
                "f": "Admin Website: content, texts, menu, structure and contact form"
            },
            {
                "v": "ewallet",
                "l": "ewallet",
                "f": "E-Wallet"
            },
            {
                "v": "Orders_view",
                "l": "Orders_view",
                "f": "Orders"
            },
            {
                "v": "Collections_view",
                "l": "Collections_view",
                "f": "Collections"
            },
            {
                "v": "Banners_view",
                "l": "Banners_view",
                "f": "Banners"
            },
            {
                "v": "Subscribers_view",
                "l": "Subscribers_view",
                "f": "Subscribers"
            },
            {
                "v": "Messages_view",
                "l": "Messages_view",
                "f": "Messages"
            }
        ]
    }
];

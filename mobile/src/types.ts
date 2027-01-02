export type User = {
  id: number
  name: string
  email: string
  email_verified_at?: string | null
  two_factor_enabled?: boolean
  inbox?: boolean
  web_orders?: boolean
  manage_shop?: boolean
}

export type Address = {
  id?: number
  address: string
}

export type Customer = {
  id: number
  name: string
  phone: string
  code?: string | null // v3: CUS-000123
  type?: string | null // retail | wholesale | business
  orders_count?: number
  total_spent?: number
  addresses: Address[]
  totals?: {
    spend: number
    paid: number
    due: number
  }
  recent_order_notes?: OrderNote[]
  recent_invoices?: Invoice[]
}

export type OrderNote = {
  id: number
  customer_id?: number | null
  invoice_id?: number | null
  name: string
  phone: string
  address: string
  product_list: string
  paid: number
  due: number
  total: number
  customer?: Customer | null
  invoice?: Invoice | null
}

export type TrackingLog = {
  status: string
  message?: string | null
  checked_at: string
}

export type Invoice = {
  id: number
  customer_id?: number | null
  order_note_id?: number | null
  invoice_id: string
  stead_fast_id?: string | null
  courier?: string | null
  pathao_consignment_id?: string | null
  carrybee_consignment_id?: string | null
  delivery_status?: string | null
  delivery_status_checked_at?: string | null
  tracking_logs?: TrackingLog[] | null
  wgt?: string | null
  name: string
  phone: string
  address: string
  cod: number
  delivery_type: number
  total: number
  // v3 additive fields (older servers omit them)
  grand_total?: number
  paid?: number
  due?: number
  payment_status?: string | null
  fulfillment_status?: string | null
  /** Normalised state: confirmed | fulfilling | shipped | delivered | returned | cancelled (+ pre-order states) */
  fulfillment?: string
  stock_state?: string | null
  instruction?: string | null
  notes?: string | null
  customer?: Customer | null
  order_note?: OrderNote | null
  created_at?: string | null
  items?: { id: number; product_variant_id?: number | null; name: string; sku?: string | null; qty: number; unit_price: number; discount: number; line_total: number; available?: number }[]
  // sent by GET /invoices/{id} only
  line_editable?: boolean
  can_edit_price?: boolean
  delivery_charge?: number
  print_urls: {
    packaging_slip: string
    instruction_pdf: string
    combined_receipt: string
    logo_pdf: string
    a4_pdf: string
    fulfillment_slip: string
  }
}

export type ProductVariant = {
  id: number
  product_id: number
  variant_name?: string | null
  sku?: string | null
  cost_price: number
  sale_price: number
  stock: number
  is_active?: boolean // false = disabled but still stocked; server rejects selling it
  product_name?: string
  label?: string
}

export type Product = {
  id: number
  name: string
  sku?: string | null
  description?: string | null
  total_stock: number
  variants: ProductVariant[]
}

export type PurchaseImportItem = {
  id: number
  product_id?: number | null
  product_variant_id?: number | null
  product_name: string
  variant_name?: string | null
  sku?: string | null
  quantity: number
  unit_cost: number
  total_cost: number
}

export type PurchaseImport = {
  id: number
  original_filename: string
  supplier?: string | null
  invoice_number?: string | null
  invoice_date?: string | null
  total_amount: number
  status: string
  created_at?: string
  items?: PurchaseImportItem[]
  items_count?: number
}

export type SelectOption = {
  value: string
  label: string
  subtitle?: string
}

export type PaginationMeta = {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

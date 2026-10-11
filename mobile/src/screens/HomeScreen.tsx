import { MaterialCommunityIcons } from '@expo/vector-icons'
import * as DocumentPicker from 'expo-document-picker'
import * as Linking from 'expo-linking'
import React, { useEffect, useState } from 'react'
import { BackHandler, Image, Modal, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native'

import { useAuth } from '../AuthContext'
import { apiRequest } from '../api'
import {
  AppModal,
  Button,
  Card,
  EmptyState,
  Input,
  KeyValue,
  LoadingCard,
  Screen,
  SectionTitle,
  SelectField,
  StatGrid,
} from '../components'
import { ThemeColors, useTheme } from '../theme'
import { useToast } from '../Toast'
import { APP_LOGO } from '../brand'
import { PreordersModule } from './PreordersModule'
import type {
  Customer,
  Invoice,
  OrderNote,
  PaginationMeta,
  Product,
  ProductVariant,
  PurchaseImport,
  PurchaseImportItem,
  SelectOption,
} from '../types'

function customerToOption(customer: Customer): SelectOption {
  return {
    value: String(customer.id),
    label: customer.name,
    subtitle: customer.phone,
  }
}

type TabKey = 'dashboard' | 'customers' | 'orders' | 'invoices' | 'preorders' | 'products' | 'imports' | 'settings'

type MenuIconName = React.ComponentProps<typeof MaterialCommunityIcons>['name']

const menuItems: Array<{ key: TabKey; label: string; icon: MenuIconName; description: string }> = [
  { key: 'dashboard', label: 'Home', icon: 'home-variant-outline', description: 'Live overview, fraud check, and recent activity.' },
  { key: 'customers', label: 'Customers', icon: 'account-group-outline', description: 'Profiles, addresses, totals, and history.' },
  { key: 'orders', label: 'Order Notes', icon: 'clipboard-text-outline', description: 'Capture orders before invoice conversion.' },
  { key: 'invoices', label: 'Invoices', icon: 'file-document-outline', description: 'Billing, courier booking, and printing.' },
  { key: 'preorders', label: 'Pre-orders', icon: 'package-variant-closed-plus', description: 'Deposits, goods on the way, and ready-to-ship orders.' },
  { key: 'products', label: 'Products', icon: 'package-variant-closed', description: 'Search catalog, variants, SKU, and stock.' },
  { key: 'imports', label: 'Imports', icon: 'database-import-outline', description: 'Upload supplier PDFs and confirm stock.' },
  { key: 'settings', label: 'Settings', icon: 'cog-outline', description: 'Profile, appearance, password, and WhatsApp.' },
]

function money(value: number | undefined) {
  return `${(value ?? 0).toFixed(2)} Tk`
}

function courierLabel(invoice: Invoice) {
  if (invoice.courier === 'steadfast') return 'Steadfast'
  if (invoice.courier === 'pathao') return 'Pathao'
  if (invoice.courier === 'carrybee') return 'Carrybee'
  return 'Not booked'
}

function trackingId(invoice: Invoice) {
  return invoice.stead_fast_id || invoice.pathao_consignment_id || invoice.carrybee_consignment_id || null
}

function isBooked(invoice: Invoice) {
  return Boolean(invoice.stead_fast_id || invoice.pathao_consignment_id || invoice.carrybee_consignment_id)
}

export function HomeScreen() {
  const { token, user, signOut, refreshUser } = useAuth()
  const { colors } = useTheme()
  const [tab, setTab] = useState<TabKey>('dashboard')
  const [quickActionsVisible, setQuickActionsVisible] = useState(false)
  const [moreMenuVisible, setMoreMenuVisible] = useState(false)
  const [brandImageFailed, setBrandImageFailed] = useState(false)
  const styles = createStyles(colors)

  useEffect(() => {
    if (!moreMenuVisible) {
      return
    }

    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      setMoreMenuVisible(false)
      return true
    })

    return () => subscription.remove()
  }, [moreMenuVisible])

  if (!token) {
    return null
  }

  return (
    <SafeAreaView style={styles.appShell}>
      <View style={styles.content}>
        {tab === 'dashboard' && <DashboardModule token={token} userName={user?.name ?? 'Team'} />}
        {tab === 'customers' && <CustomersModule token={token} />}
        {tab === 'orders' && <OrderNotesModule token={token} />}
        {tab === 'invoices' && <InvoicesModule token={token} />}
        {tab === 'preorders' && <PreordersModule token={token} />}
        {tab === 'products' && <ProductsModule token={token} />}
        {tab === 'imports' && <ImportsModule token={token} />}
        {tab === 'settings' && <SettingsModule token={token} refreshUser={refreshUser} signOut={signOut} />}
      </View>

      <View style={styles.tabBar}>
        <Pressable onPress={() => setTab('dashboard')} style={[styles.menuButton, tab === 'dashboard' && styles.menuButtonActive]}>
          <MaterialCommunityIcons name="home-variant-outline" size={22} color={tab === 'dashboard' ? colors.onBrand : colors.textStrong} />
          <Text style={[styles.menuLabel, tab === 'dashboard' && styles.menuLabelActive]}>Home</Text>
        </Pressable>

        <Pressable onPress={() => setQuickActionsVisible(true)} style={[styles.menuButton, styles.menuButtonCenter]}>
          <MaterialCommunityIcons name="plus-circle" size={24} color={colors.onBrand} />
          <Text style={[styles.menuLabel, styles.menuLabelActive]}>Create</Text>
        </Pressable>

        <Pressable onPress={() => setMoreMenuVisible(true)} style={styles.menuButton}>
          <MaterialCommunityIcons name="view-grid-outline" size={22} color={colors.textStrong} />
          <Text style={styles.menuLabel}>More</Text>
        </Pressable>
      </View>

      <Modal visible={quickActionsVisible} transparent animationType="slide" onRequestClose={() => setQuickActionsVisible(false)}>
        <Pressable style={styles.overlay} onPress={() => setQuickActionsVisible(false)}>
          <Pressable style={styles.bottomSheet} onPress={() => {}}>
            <Text style={styles.drawerTitle}>Quick Actions</Text>
            <Text style={styles.drawerSubtitle}>Create the most common records without leaving your current flow.</Text>

            <Pressable
              style={styles.quickActionCard}
              onPress={() => {
                setTab('customers')
                setQuickActionsVisible(false)
              }}
            >
              <View style={styles.quickActionIcon}>
                <MaterialCommunityIcons name="account-plus-outline" size={20} color={colors.onBrand} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.quickActionTitle}>Add Customer</Text>
                <Text style={styles.quickActionText}>Create a customer profile with phone and delivery addresses.</Text>
              </View>
            </Pressable>

            <Pressable
              style={styles.quickActionCard}
              onPress={() => {
                setTab('invoices')
                setQuickActionsVisible(false)
              }}
            >
              <View style={styles.quickActionIcon}>
                <MaterialCommunityIcons name="file-document-plus-outline" size={20} color={colors.onBrand} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.quickActionTitle}>Add Invoice</Text>
                <Text style={styles.quickActionText}>Start billing, courier booking, and print-ready fulfillment.</Text>
              </View>
            </Pressable>

            <Pressable
              style={styles.quickActionCard}
              onPress={() => {
                setTab('preorders')
                setQuickActionsVisible(false)
              }}
            >
              <View style={styles.quickActionIcon}>
                <MaterialCommunityIcons name="package-variant-closed-plus" size={20} color={colors.onBrand} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.quickActionTitle}>Add Pre-order</Text>
                <Text style={styles.quickActionText}>Take a deposit now for goods that are not in stock yet.</Text>
              </View>
            </Pressable>

            <Pressable
              style={styles.quickActionCard}
              onPress={() => {
                setTab('orders')
                setQuickActionsVisible(false)
              }}
            >
              <View style={styles.quickActionIcon}>
                <MaterialCommunityIcons name="clipboard-plus-outline" size={20} color={colors.onBrand} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={styles.quickActionTitle}>Add Order</Text>
                <Text style={styles.quickActionText}>Capture order details fast and convert them to invoices later.</Text>
              </View>
            </Pressable>
          </Pressable>
        </Pressable>
      </Modal>

      {moreMenuVisible && (
        <View style={styles.overlayRoot}>
          <View style={styles.overlayRow}>
          <Pressable style={styles.overlayFill} onPress={() => setMoreMenuVisible(false)} />
          <View style={styles.sideDrawer}>
            <View style={styles.brandHeader}>
              {brandImageFailed ? (
                <View style={[styles.brandMark, styles.brandFallback]}>
                  <MaterialCommunityIcons name="bowl-mix-outline" size={24} color={colors.brand} />
                </View>
              ) : (
                <Image source={APP_LOGO} style={styles.brandMark} resizeMode="cover" onError={() => setBrandImageFailed(true)} />
              )}
              <View style={{ flex: 1 }}>
                <Text style={styles.brandName}>Scoopy Sheet X Happy Pixel</Text>
                <Text style={styles.brandCaption}>Operations Console</Text>
              </View>
            </View>

            <ScrollView
              style={styles.sideDrawerScroll}
              contentContainerStyle={styles.sideDrawerScrollContent}
              showsVerticalScrollIndicator={false}
            >
              {menuItems.map((item) => (
                <Pressable
                  key={item.key}
                  style={[styles.sideItem, tab === item.key && styles.sideItemActive]}
                  onPress={() => {
                    setTab(item.key)
                    setMoreMenuVisible(false)
                  }}
                >
                  <View style={[styles.sideItemIcon, tab === item.key && styles.sideItemIconActive]}>
                    <MaterialCommunityIcons
                      name={item.icon}
                      size={20}
                      color={tab === item.key ? colors.onBrand : colors.textStrong}
                    />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={styles.sideItemTitle}>{item.label}</Text>
                    <Text style={styles.sideItemText}>{item.description}</Text>
                  </View>
                </Pressable>
              ))}
            </ScrollView>
          </View>
          </View>
        </View>
      )}
    </SafeAreaView>
  )
}

function DashboardModule({ token, userName }: { token: string; userName: string }) {
  const toast = useToast()
  const [loading, setLoading] = useState(true)
  const [stats, setStats] = useState<any>(null)
  const [preorder, setPreorder] = useState<any>(null)
  const [recentInvoices, setRecentInvoices] = useState<Invoice[]>([])
  const [recentOrders, setRecentOrders] = useState<OrderNote[]>([])
  const [phone, setPhone] = useState('')
  const [fraudResult, setFraudResult] = useState<any>(null)

  const load = async () => {
    setLoading(true)
    try {
      const result = await apiRequest<{
        stats: any
        preorder?: any
        recent_invoices: Invoice[]
        recent_order_notes: OrderNote[]
      }>('/dashboard', { token })

      setStats(result.stats)
      setPreorder(result.preorder ?? null)
      setRecentInvoices(result.recent_invoices)
      setRecentOrders(result.recent_order_notes)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  const runFraudCheck = async () => {
    try {
      const result = await apiRequest<any>('/fraud-check', {
        token,
        method: 'POST',
        body: { phone },
      })
      setFraudResult(result)
      toast.success('Fraud check completed', result.note ?? result.reason ?? 'Customer status reviewed.')
    } catch (error) {
      toast.error('Fraud check failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  return (
    <Screen title={`Welcome back, ${userName}`} subtitle="Fast operations, delivery actions, and stock visibility.">
      {loading || !stats ? (
        <LoadingCard />
      ) : (
        <StatGrid
          stats={[
            { label: 'Customers', value: String(stats.customers), tone: 'brand' },
            { label: 'Order Notes', value: String(stats.order_notes), tone: 'accent' },
            { label: 'Invoices', value: String(stats.invoices), tone: 'success' },
            { label: 'Products', value: String(stats.products), tone: 'brand' },
            { label: 'Revenue', value: money(stats.revenue_total), tone: 'success' },
            { label: 'Due Total', value: money(stats.order_note_due_total), tone: 'accent' },
          ]}
        />
      )}

      {preorder ? (
        <>
          <SectionTitle title="Pre-orders" />
          <StatGrid
            stats={[
              { label: 'Deposits held', value: money(preorder.deposits_held), tone: 'success' },
              { label: 'Open', value: String(preorder.open_preorders), tone: 'brand' },
              { label: 'Ready to ship', value: String(preorder.ready_to_ship), tone: 'accent' },
              { label: 'Waiting to arrive', value: String(preorder.awaiting_arrival), tone: 'brand' },
            ]}
          />
        </>
      ) : null}

      <Card>
        <SectionTitle title="Fraud Check" />
        <Input label="Phone number" value={phone} onChangeText={setPhone} keyboardType="phone-pad" />
        <Button label="Run check" onPress={runFraudCheck} />
        {fraudResult ? (
          <>
            <KeyValue label="Approved" value={fraudResult.approved ? 'Yes' : 'No'} />
            <KeyValue label="Note" value={fraudResult.note ?? fraudResult.reason ?? '-'} />
          </>
        ) : null}
      </Card>

      <Card>
        <SectionTitle title="Recent Invoices" />
        {recentInvoices.length ? (
          recentInvoices.map((invoice) => (
            <KeyValue key={invoice.id} label={invoice.invoice_id} value={`${invoice.name} • ${money(invoice.total)}`} />
          ))
        ) : (
          <EmptyState title="No invoices yet" subtitle="Recent invoices will appear here." />
        )}
      </Card>

      <Card>
        <SectionTitle title="Recent Order Notes" />
        {recentOrders.length ? (
          recentOrders.map((order) => (
            <KeyValue key={order.id} label={order.name} value={`${order.phone} • ${money(order.total)}`} />
          ))
        ) : (
          <EmptyState title="No order notes yet" subtitle="Recent notes will appear here." />
        )}
      </Card>
    </Screen>
  )
}

function CustomersModule({ token }: { token: string }) {
  const toast = useToast()
  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<Customer[]>([])
  const [query, setQuery] = useState('')
  const [selected, setSelected] = useState<Customer | null>(null)
  const [modalVisible, setModalVisible] = useState(false)
  const [form, setForm] = useState({ id: 0, name: '', phone: '', addresses: [''] })

  const resetForm = () => {
    setSelected(null)
    setForm({ id: 0, name: '', phone: '', addresses: [''] })
  }

  const openCreate = () => {
    resetForm()
    setModalVisible(true)
  }

  const closeModal = () => {
    setModalVisible(false)
    resetForm()
  }

  const load = async (search = query) => {
    setLoading(true)
    try {
      const result = await apiRequest<{ data: Customer[]; meta: PaginationMeta }>(`/customers?q=${encodeURIComponent(search)}`, {
        token,
      })
      setItems(result.data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load('')
  }, [])

  const save = async () => {
    const payload = {
      name: form.name,
      phone: form.phone,
      addresses: form.addresses.filter(Boolean).map((address) => ({ address })),
    }

    try {
      if (form.id) {
        await apiRequest(`/customers/${form.id}`, { token, method: 'PUT', body: payload })
      } else {
        await apiRequest('/customers', { token, method: 'POST', body: payload })
      }
      closeModal()
      await load()
      toast.success('Customer saved', 'Customer information updated successfully.')
    } catch (error) {
      toast.error('Save failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const openEdit = async (customer: Customer) => {
    try {
      const result = await apiRequest<{ data: Customer }>(`/customers/${customer.id}`, { token })
      setSelected(result.data)
      setForm({
        id: result.data.id,
        name: result.data.name,
        phone: result.data.phone,
        addresses: result.data.addresses.length ? result.data.addresses.map((item) => item.address) : [''],
      })
      setModalVisible(true)
    } catch (error) {
      toast.error('Load failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const remove = async (id: number) => {
    try {
      await apiRequest(`/customers/${id}`, { token, method: 'DELETE' })
      await load()
      toast.success('Customer removed', 'Customer deleted successfully.')
    } catch (error) {
      toast.error('Delete failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  return (
    <Screen
      title="Customers"
      subtitle="Profiles, addresses, totals, and repeat order history."
      right={<Button label="New" onPress={openCreate} />}
    >
      <Card>
        <Input label="Search" value={query} onChangeText={setQuery} placeholder="Name or phone" />
        <Button label="Find" variant="secondary" onPress={() => load(query)} />
      </Card>

      {loading ? (
        <LoadingCard />
      ) : items.length ? (
        items.map((customer) => (
          <Card key={customer.id}>
            <KeyValue label={customer.name} value={customer.phone} />
            {customer.addresses[0] ? <KeyValue label="Primary address" value={customer.addresses[0].address} /> : null}
            <View style={stylesShared.row}>
              <Button label="Edit" variant="secondary" onPress={() => openEdit(customer)} />
              <Button label="Delete" variant="danger" onPress={() => remove(customer.id)} />
            </View>
          </Card>
        ))
      ) : (
        <EmptyState title="No customers found" subtitle="Create a customer to start placing order notes and invoices." />
      )}

      <AppModal visible={modalVisible} title={form.id ? 'Edit Customer' : 'New Customer'} onClose={closeModal}>
        <Input label="Name" value={form.name} onChangeText={(value) => setForm((old) => ({ ...old, name: value }))} />
        <Input label="Phone" value={form.phone} onChangeText={(value) => setForm((old) => ({ ...old, phone: value }))} keyboardType="phone-pad" />
        {form.addresses.map((address, index) => (
          <Input
            key={`${index}-${form.id}`}
            label={`Address ${index + 1}`}
            value={address}
            onChangeText={(value) =>
              setForm((old) => ({
                ...old,
                addresses: old.addresses.map((entry, entryIndex) => (entryIndex === index ? value : entry)),
              }))
            }
          />
        ))}
        <Button label="Add address" variant="secondary" onPress={() => setForm((old) => ({ ...old, addresses: [...old.addresses, ''] }))} />
        <Button label="Save customer" onPress={save} />
        {selected?.totals ? (
          <Card>
            <KeyValue label="Spend" value={money(selected.totals.spend)} />
            <KeyValue label="Paid" value={money(selected.totals.paid)} />
            <KeyValue label="Due" value={money(selected.totals.due)} />
          </Card>
        ) : null}
      </AppModal>
    </Screen>
  )
}

function OrderNotesModule({ token }: { token: string }) {
  const toast = useToast()
  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<OrderNote[]>([])
  const [query, setQuery] = useState('')
  const [modalVisible, setModalVisible] = useState(false)
  const [form, setForm] = useState({
    id: 0,
    customer_id: '',
    name: '',
    phone: '',
    address: '',
    product_list: '',
    paid: '',
    due: '',
  })
  const [selectedCustomer, setSelectedCustomer] = useState<Customer | null>(null)
  const [customerOptions, setCustomerOptions] = useState<SelectOption[]>([])
  const [customerLoading, setCustomerLoading] = useState(false)
  const [customerMap, setCustomerMap] = useState<Record<string, Customer>>({})

  const resetForm = () => {
    setForm({ id: 0, customer_id: '', name: '', phone: '', address: '', product_list: '', paid: '', due: '' })
    setSelectedCustomer(null)
  }

  const searchCustomers = async (q: string) => {
    setCustomerLoading(true)
    try {
      const result = await apiRequest<{ data: Customer[] }>(`/customers?q=${encodeURIComponent(q)}`, { token })
      setCustomerOptions(result.data.map(customerToOption))
      setCustomerMap(Object.fromEntries(result.data.map((customer) => [String(customer.id), customer])))
    } finally {
      setCustomerLoading(false)
    }
  }

  const selectCustomer = (option: SelectOption) => {
    const customer = customerMap[option.value]
    setForm((old) => ({
      ...old,
      customer_id: option.value,
      name: customer?.name ?? old.name,
      phone: customer?.phone ?? old.phone,
      address: customer?.addresses[0]?.address ?? old.address,
    }))
    setSelectedCustomer(customer ?? null)
  }

  const openCreate = () => {
    resetForm()
    setModalVisible(true)
  }

  const closeModal = () => {
    setModalVisible(false)
    resetForm()
  }

  const load = async () => {
    setLoading(true)
    try {
      const result = await apiRequest<{ data: OrderNote[] }>(`/order-notes?q=${encodeURIComponent(query)}`, { token })
      setItems(result.data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  const save = async () => {
    const payload = {
      customer_id: form.customer_id ? Number(form.customer_id) : null,
      name: form.name,
      phone: form.phone,
      address: form.address,
      product_list: form.product_list,
      paid: Number(form.paid || 0),
      due: Number(form.due || 0),
    }

    try {
      if (form.id) {
        await apiRequest(`/order-notes/${form.id}`, { token, method: 'PUT', body: payload })
      } else {
        await apiRequest('/order-notes', { token, method: 'POST', body: payload })
      }
      closeModal()
      await load()
      toast.success('Order note saved', 'Order note updated successfully.')
    } catch (error) {
      toast.error('Save failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const openEdit = async (item: OrderNote) => {
    try {
      const result = await apiRequest<{ data: OrderNote }>(`/order-notes/${item.id}`, { token })
      const note = result.data
      setForm({
        id: note.id,
        customer_id: note.customer_id ? String(note.customer_id) : '',
        name: note.name,
        phone: note.phone,
        address: note.address,
        product_list: note.product_list,
        paid: String(note.paid),
        due: String(note.due),
      })
      setSelectedCustomer(note.customer ?? null)
      setModalVisible(true)
    } catch (error) {
      toast.error('Load failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const convert = async (id: number) => {
    try {
      await apiRequest(`/order-notes/${id}/convert`, { token, method: 'POST' })
      await load()
      toast.success('Converted', 'Order note converted to invoice successfully.')
    } catch (error) {
      toast.error('Convert failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const remove = async (id: number) => {
    try {
      await apiRequest(`/order-notes/${id}`, { token, method: 'DELETE' })
      await load()
      toast.success('Order note removed', 'Order note deleted successfully.')
    } catch (error) {
      toast.error('Delete failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  return (
    <Screen
      title="Order Notes"
      subtitle="Quick intake, due tracking, and invoice conversion."
      right={<Button label="New" onPress={openCreate} />}
    >
      <Card>
        <Input label="Search" value={query} onChangeText={setQuery} placeholder="Name, phone, or product" />
        <Button label="Find" variant="secondary" onPress={load} />
      </Card>

      {loading ? (
        <LoadingCard />
      ) : items.length ? (
        items.map((item) => (
          <Card key={item.id}>
            <KeyValue label={item.name} value={`${item.phone} • ${money(item.total)}`} />
            <KeyValue label="Products" value={item.product_list} />
            <View style={stylesShared.rowWrap}>
              <Button label="Edit" variant="secondary" onPress={() => openEdit(item)} />
              <Button label="Convert" onPress={() => convert(item.id)} />
              <Button label="Delete" variant="danger" onPress={() => remove(item.id)} />
            </View>
          </Card>
        ))
      ) : (
        <EmptyState title="No order notes yet" subtitle="Use this module to intake order information before converting to invoices." />
      )}

      <AppModal visible={modalVisible} title={form.id ? 'Edit Order Note' : 'New Order Note'} onClose={closeModal}>
        <SelectField
          label="Customer"
          placeholder="Search by name or phone…"
          value={selectedCustomer ? customerToOption(selectedCustomer) : null}
          options={customerOptions}
          loading={customerLoading}
          remote
          onOpen={() => searchCustomers('')}
          onQueryChange={searchCustomers}
          onSelect={selectCustomer}
        />
        <Input label="Name" value={form.name} onChangeText={(value) => setForm((old) => ({ ...old, name: value }))} />
        <Input label="Phone" value={form.phone} onChangeText={(value) => setForm((old) => ({ ...old, phone: value }))} keyboardType="phone-pad" />
        <Input label="Address" value={form.address} onChangeText={(value) => setForm((old) => ({ ...old, address: value }))} multiline />
        <Input label="Product list" value={form.product_list} onChangeText={(value) => setForm((old) => ({ ...old, product_list: value }))} multiline />
        <Input label="Paid" value={form.paid} onChangeText={(value) => setForm((old) => ({ ...old, paid: value }))} keyboardType="numeric" />
        <Input label="Due" value={form.due} onChangeText={(value) => setForm((old) => ({ ...old, due: value }))} keyboardType="numeric" />
        <Button label="Save order note" onPress={save} />
      </AppModal>
    </Screen>
  )
}

function InvoicesModule({ token }: { token: string }) {
  const toast = useToast()
  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<Invoice[]>([])
  const [query, setQuery] = useState('')
  const [modalVisible, setModalVisible] = useState(false)
  const [viewVisible, setViewVisible] = useState(false)
  const [selectedInvoice, setSelectedInvoice] = useState<Invoice | null>(null)
  const [form, setForm] = useState({
    id: 0,
    customer_id: '',
    order_note_id: '',
    wgt: '0.1',
    name: '',
    phone: '',
    address: '',
    delivery_type: '2',
    cod: '0',
    total: '0',
    instruction: '',
    notes: '',
  })
  const [selectedCustomer, setSelectedCustomer] = useState<Customer | null>(null)
  const [customerOptions, setCustomerOptions] = useState<SelectOption[]>([])
  const [customerLoading, setCustomerLoading] = useState(false)
  const [customerMap, setCustomerMap] = useState<Record<string, Customer>>({})

  const resetForm = () => {
    setForm({
      id: 0,
      customer_id: '',
      order_note_id: '',
      wgt: '0.1',
      name: '',
      phone: '',
      address: '',
      delivery_type: '2',
      cod: '0',
      total: '0',
      instruction: '',
      notes: '',
    })
    setSelectedCustomer(null)
  }

  const searchCustomers = async (q: string) => {
    setCustomerLoading(true)
    try {
      const result = await apiRequest<{ data: Customer[] }>(`/customers?q=${encodeURIComponent(q)}`, { token })
      setCustomerOptions(result.data.map(customerToOption))
      setCustomerMap(Object.fromEntries(result.data.map((customer) => [String(customer.id), customer])))
    } finally {
      setCustomerLoading(false)
    }
  }

  const selectCustomer = (option: SelectOption) => {
    const customer = customerMap[option.value]
    setForm((old) => ({
      ...old,
      customer_id: option.value,
      name: customer?.name ?? old.name,
      phone: customer?.phone ?? old.phone,
      address: customer?.addresses[0]?.address ?? old.address,
    }))
    setSelectedCustomer(customer ?? null)
  }

  const populateForm = (invoice: Invoice) => {
    setForm({
      id: invoice.id,
      customer_id: invoice.customer_id ? String(invoice.customer_id) : '',
      order_note_id: invoice.order_note_id ? String(invoice.order_note_id) : '',
      wgt: invoice.wgt ?? '0.1',
      name: invoice.name,
      phone: invoice.phone,
      address: invoice.address,
      delivery_type: String(invoice.delivery_type),
      cod: String(invoice.cod),
      total: String(invoice.total),
      instruction: invoice.instruction ?? '',
      notes: invoice.notes ?? '',
    })
    setSelectedCustomer(invoice.customer ?? null)
  }

  const openCreate = () => {
    setSelectedInvoice(null)
    setViewVisible(false)
    resetForm()
    setModalVisible(true)
  }

  const closeModal = () => {
    setModalVisible(false)
    resetForm()
  }

  const closeView = () => {
    setViewVisible(false)
    setSelectedInvoice(null)
  }

  const load = async () => {
    setLoading(true)
    try {
      const result = await apiRequest<{ data: Invoice[] }>(`/invoices?q=${encodeURIComponent(query)}`, { token })
      setItems(result.data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  const save = async () => {
    const payload = {
      customer_id: form.customer_id ? Number(form.customer_id) : null,
      order_note_id: form.order_note_id ? Number(form.order_note_id) : null,
      wgt: form.wgt,
      name: form.name,
      phone: form.phone,
      address: form.address,
      delivery_type: Number(form.delivery_type),
      cod: Number(form.cod || 0),
      total: Number(form.total || 0),
      instruction: form.instruction,
      notes: form.notes,
    }

    try {
      if (form.id) {
        await apiRequest(`/invoices/${form.id}`, { token, method: 'PUT', body: payload })
        closeModal()
        await load()
        toast.success('Invoice saved', 'Invoice updated successfully.')
      } else {
        const result = await apiRequest<{ data: Invoice }>('/invoices', { token, method: 'POST', body: payload })
        closeModal()
        await load()
        toast.success('Invoice created', 'Choose a courier to book delivery.')
        openCourier(result.data)
      }
    } catch (error) {
      toast.error('Save failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const openEdit = async (item: Invoice) => {
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${item.id}`, { token })
      const invoice = result.data

      setViewVisible(false)
      populateForm(invoice)
      setModalVisible(true)
    } catch (error) {
      toast.error('Load failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const openView = async (item: Invoice) => {
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${item.id}`, { token })
      setSelectedInvoice(result.data)
      setViewVisible(true)
    } catch (error) {
      toast.error('Load failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const remove = async (id: number) => {
    try {
      await apiRequest(`/invoices/${id}`, { token, method: 'DELETE' })
      await load()
      toast.success('Invoice removed', 'Invoice deleted successfully.')
    } catch (error) {
      toast.error('Delete failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const refreshTracking = async (id: number) => {
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${id}/refresh-tracking`, { token, method: 'POST' })
      if (selectedInvoice?.id === id) {
        setSelectedInvoice(result.data)
      }
      await load()
      toast.success('Status refreshed', result.data.delivery_status ? `Status: ${result.data.delivery_status}` : 'No status yet.')
    } catch (error) {
      toast.error('Refresh failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const directPrint = async (id: number, type: string) => {
    try {
      await apiRequest(`/invoices/${id}/direct-print?type=${type}`, { token, method: 'POST' })
      toast.success('Print queued', 'The server-side print command was sent.')
    } catch (error) {
      toast.error('Print failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const [courierModalVisible, setCourierModalVisible] = useState(false)
  const [courierInvoice, setCourierInvoice] = useState<Invoice | null>(null)
  const [courierStep, setCourierStep] = useState<'choose' | 'pathao' | 'carrybee'>('choose')
  const [courierBooking, setCourierBooking] = useState(false)

  const emptyCourierForm = () => ({
    city: null as SelectOption | null,
    zone: null as SelectOption | null,
    area: null as SelectOption | null,
    weight: '0.5',
    description: '',
  })

  const [pathaoCities, setPathaoCities] = useState<SelectOption[]>([])
  const [pathaoZones, setPathaoZones] = useState<SelectOption[]>([])
  const [pathaoAreas, setPathaoAreas] = useState<SelectOption[]>([])
  const [pathaoLoading, setPathaoLoading] = useState({ cities: false, zones: false, areas: false })
  const [pathaoForm, setPathaoForm] = useState(emptyCourierForm())

  const [carrybeeCities, setCarrybeeCities] = useState<SelectOption[]>([])
  const [carrybeeZones, setCarrybeeZones] = useState<SelectOption[]>([])
  const [carrybeeAreas, setCarrybeeAreas] = useState<SelectOption[]>([])
  const [carrybeeLoading, setCarrybeeLoading] = useState({ cities: false, zones: false, areas: false })
  const [carrybeeForm, setCarrybeeForm] = useState({ ...emptyCourierForm(), weight: '500' })

  const openCourier = (invoice: Invoice) => {
    setCourierInvoice(invoice)
    setCourierStep('choose')
    setCourierModalVisible(true)
  }

  const closeCourier = () => {
    setCourierModalVisible(false)
    setCourierInvoice(null)
    setCourierStep('choose')
    setPathaoForm(emptyCourierForm())
    setCarrybeeForm({ ...emptyCourierForm(), weight: '500' })
    setPathaoZones([])
    setPathaoAreas([])
    setCarrybeeZones([])
    setCarrybeeAreas([])
  }

  const afterCourierBooked = async (updatedInvoice: Invoice) => {
    if (selectedInvoice?.id === updatedInvoice.id) {
      setSelectedInvoice(updatedInvoice)
    }
    await load()
    closeCourier()
  }

  const submitSteadfast = async () => {
    if (!courierInvoice) {
      return
    }
    setCourierBooking(true)
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${courierInvoice.id}/steadfast`, {
        token,
        method: 'POST',
      })
      toast.success('Steadfast booked', 'Courier booking completed.')
      await afterCourierBooked(result.data)
    } catch (error) {
      toast.error('Steadfast failed', error instanceof Error ? error.message : 'Try again.')
    } finally {
      setCourierBooking(false)
    }
  }

  const loadPathaoCities = async () => {
    if (pathaoCities.length) {
      return
    }
    setPathaoLoading((old) => ({ ...old, cities: true }))
    try {
      const result = await apiRequest<{ data: Array<{ city_id: number; city_name: string }> }>('/pathao/cities', { token })
      setPathaoCities(result.data.map((city) => ({ value: String(city.city_id), label: city.city_name })))
    } finally {
      setPathaoLoading((old) => ({ ...old, cities: false }))
    }
  }

  const selectPathaoCity = async (option: SelectOption) => {
    setPathaoForm((old) => ({ ...old, city: option, zone: null, area: null }))
    setPathaoZones([])
    setPathaoAreas([])
    setPathaoLoading((old) => ({ ...old, zones: true }))
    try {
      const result = await apiRequest<{ data: Array<{ zone_id: number; zone_name: string }> }>(
        `/pathao/cities/${option.value}/zones`,
        { token },
      )
      setPathaoZones(result.data.map((zone) => ({ value: String(zone.zone_id), label: zone.zone_name })))
    } finally {
      setPathaoLoading((old) => ({ ...old, zones: false }))
    }
  }

  const selectPathaoZone = async (option: SelectOption) => {
    setPathaoForm((old) => ({ ...old, zone: option, area: null }))
    setPathaoAreas([])
    setPathaoLoading((old) => ({ ...old, areas: true }))
    try {
      const result = await apiRequest<{ data: Array<{ area_id: number; area_name: string }> }>(
        `/pathao/zones/${option.value}/areas`,
        { token },
      )
      setPathaoAreas(result.data.map((area) => ({ value: String(area.area_id), label: area.area_name })))
    } finally {
      setPathaoLoading((old) => ({ ...old, areas: false }))
    }
  }

  const submitPathao = async () => {
    if (!courierInvoice || !pathaoForm.city || !pathaoForm.zone) {
      toast.error('Missing info', 'Please select a city and zone.')
      return
    }
    setCourierBooking(true)
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${courierInvoice.id}/pathao`, {
        token,
        method: 'POST',
        body: {
          recipient_city: Number(pathaoForm.city.value),
          recipient_zone: Number(pathaoForm.zone.value),
          recipient_area: pathaoForm.area ? Number(pathaoForm.area.value) : null,
          item_weight: Number(pathaoForm.weight || 0.5),
          item_description: pathaoForm.description || undefined,
        },
      })
      toast.success('Pathao booked', 'Courier booking completed.')
      await afterCourierBooked(result.data)
    } catch (error) {
      toast.error('Pathao failed', error instanceof Error ? error.message : 'Try again.')
    } finally {
      setCourierBooking(false)
    }
  }

  const loadCarrybeeCities = async () => {
    if (carrybeeCities.length) {
      return
    }
    setCarrybeeLoading((old) => ({ ...old, cities: true }))
    try {
      const result = await apiRequest<{ data: Array<{ id: number; name: string }> }>('/carrybee/cities', { token })
      setCarrybeeCities(result.data.map((city) => ({ value: String(city.id), label: city.name })))
    } finally {
      setCarrybeeLoading((old) => ({ ...old, cities: false }))
    }
  }

  const selectCarrybeeCity = async (option: SelectOption) => {
    setCarrybeeForm((old) => ({ ...old, city: option, zone: null, area: null }))
    setCarrybeeZones([])
    setCarrybeeAreas([])
    setCarrybeeLoading((old) => ({ ...old, zones: true }))
    try {
      const result = await apiRequest<{ data: Array<{ id: number; name: string }> }>(
        `/carrybee/cities/${option.value}/zones`,
        { token },
      )
      setCarrybeeZones(result.data.map((zone) => ({ value: String(zone.id), label: zone.name })))
    } finally {
      setCarrybeeLoading((old) => ({ ...old, zones: false }))
    }
  }

  const selectCarrybeeZone = async (option: SelectOption) => {
    setCarrybeeForm((old) => ({ ...old, zone: option, area: null }))
    setCarrybeeAreas([])
    if (!carrybeeForm.city) {
      return
    }
    setCarrybeeLoading((old) => ({ ...old, areas: true }))
    try {
      const result = await apiRequest<{ data: Array<{ id: number; name: string }> }>(
        `/carrybee/cities/${carrybeeForm.city.value}/zones/${option.value}/areas`,
        { token },
      )
      setCarrybeeAreas(result.data.map((area) => ({ value: String(area.id), label: area.name })))
    } finally {
      setCarrybeeLoading((old) => ({ ...old, areas: false }))
    }
  }

  const submitCarrybee = async () => {
    if (!courierInvoice || !carrybeeForm.city || !carrybeeForm.zone) {
      toast.error('Missing info', 'Please select a city and zone.')
      return
    }
    setCourierBooking(true)
    try {
      const result = await apiRequest<{ data: Invoice }>(`/invoices/${courierInvoice.id}/carrybee`, {
        token,
        method: 'POST',
        body: {
          recipient_city: Number(carrybeeForm.city.value),
          recipient_zone: Number(carrybeeForm.zone.value),
          recipient_area: carrybeeForm.area ? Number(carrybeeForm.area.value) : null,
          item_weight: Math.round(Number(carrybeeForm.weight || 500)),
          item_description: carrybeeForm.description || undefined,
        },
      })
      toast.success('Carrybee booked', 'Courier booking completed.')
      await afterCourierBooked(result.data)
    } catch (error) {
      toast.error('Carrybee failed', error instanceof Error ? error.message : 'Try again.')
    } finally {
      setCourierBooking(false)
    }
  }

  return (
    <Screen
      title="Invoices"
      subtitle="Courier booking, print actions, and customer fulfillment."
      right={<Button label="New" onPress={openCreate} />}
    >
      <Card>
        <Input label="Search" value={query} onChangeText={setQuery} placeholder="Invoice ID, name, or phone" />
        <Button label="Find" variant="secondary" onPress={load} />
      </Card>

      {loading ? (
        <LoadingCard />
      ) : items.length ? (
        items.map((item) => (
          <Card key={item.id}>
            <KeyValue label={item.invoice_id} value={`${item.name} • ${money(item.total)}`} />
            <KeyValue label="Courier" value={`${courierLabel(item)}${trackingId(item) ? ` • ${trackingId(item)}` : ''}`} />
            <KeyValue label="Status" value={item.delivery_status ?? 'Pending'} />
            <View style={stylesShared.rowWrap}>
              <Button label="View" variant="secondary" onPress={() => openView(item)} />
              <Button label="Edit" variant="secondary" onPress={() => openEdit(item)} />
              {isBooked(item) ? (
                <Button label="Track" onPress={() => refreshTracking(item.id)} />
              ) : (
                <Button label="Book" onPress={() => openCourier(item)} />
              )}
              <Button label="Slip" variant="secondary" onPress={() => Linking.openURL(item.print_urls.packaging_slip)} />
              <Button label="Delete" variant="danger" onPress={() => remove(item.id)} />
            </View>
            <View style={stylesShared.rowWrap}>
              <Button label="Instruction" variant="secondary" onPress={() => Linking.openURL(item.print_urls.instruction_pdf)} />
              <Button label="Combined" variant="secondary" onPress={() => Linking.openURL(item.print_urls.combined_receipt)} />
              <Button label="Logo" variant="secondary" onPress={() => Linking.openURL(item.print_urls.logo_pdf)} />
              <Button label="Server Print" variant="secondary" onPress={() => directPrint(item.id, 'packaging-slip')} />
            </View>
          </Card>
        ))
      ) : (
        <EmptyState title="No invoices found" subtitle="Create invoices directly or convert them from order notes." />
      )}

      <AppModal visible={modalVisible} title={form.id ? 'Edit Invoice' : 'New Invoice'} onClose={closeModal}>
        <SelectField
          label="Customer"
          placeholder="Search by name or phone…"
          value={selectedCustomer ? customerToOption(selectedCustomer) : null}
          options={customerOptions}
          loading={customerLoading}
          remote
          onOpen={() => searchCustomers('')}
          onQueryChange={searchCustomers}
          onSelect={selectCustomer}
        />
        <Input label="Order Note ID" value={form.order_note_id} onChangeText={(value) => setForm((old) => ({ ...old, order_note_id: value }))} keyboardType="numeric" />
        <Input label="Weight" value={form.wgt} onChangeText={(value) => setForm((old) => ({ ...old, wgt: value }))} />
        <Input label="Name" value={form.name} onChangeText={(value) => setForm((old) => ({ ...old, name: value }))} />
        <Input label="Phone" value={form.phone} onChangeText={(value) => setForm((old) => ({ ...old, phone: value }))} keyboardType="phone-pad" />
        <Input label="Address" value={form.address} onChangeText={(value) => setForm((old) => ({ ...old, address: value }))} multiline />
        <Input label="Delivery Type (1=advance, 2=delivery)" value={form.delivery_type} onChangeText={(value) => setForm((old) => ({ ...old, delivery_type: value }))} keyboardType="numeric" />
        <Input label="COD" value={form.cod} onChangeText={(value) => setForm((old) => ({ ...old, cod: value }))} keyboardType="numeric" />
        <Input label="Total" value={form.total} onChangeText={(value) => setForm((old) => ({ ...old, total: value }))} keyboardType="numeric" />
        <Input label="Instruction" value={form.instruction} onChangeText={(value) => setForm((old) => ({ ...old, instruction: value }))} multiline />
        <Input label="Notes" value={form.notes} onChangeText={(value) => setForm((old) => ({ ...old, notes: value }))} multiline />
        <Button label="Save invoice" onPress={save} />
      </AppModal>

      <AppModal visible={viewVisible} title={selectedInvoice?.invoice_id ?? 'Invoice'} onClose={closeView}>
        {selectedInvoice ? (
          <>
            <Card>
              <SectionTitle title="Invoice Details" />
              <KeyValue label="Customer" value={selectedInvoice.name} />
              <KeyValue label="Phone" value={selectedInvoice.phone} />
              <KeyValue label="Address" value={selectedInvoice.address} />
              <KeyValue label="Delivery Type" value={selectedInvoice.delivery_type === 1 ? 'Advance' : 'Delivery'} />
              <KeyValue label="Weight" value={selectedInvoice.wgt ?? '-'} />
              <KeyValue label="COD" value={money(selectedInvoice.cod)} />
              <KeyValue label="Total" value={money(selectedInvoice.total)} />
              <KeyValue label="Courier" value={courierLabel(selectedInvoice)} />
              <KeyValue label="Tracking ID" value={trackingId(selectedInvoice) ?? 'Not booked'} />
              <KeyValue label="Delivery Status" value={selectedInvoice.delivery_status ?? 'Pending'} />
              {selectedInvoice.delivery_status_checked_at ? (
                <KeyValue label="Last Checked" value={new Date(selectedInvoice.delivery_status_checked_at).toLocaleString()} />
              ) : null}
            </Card>

            <Card>
              <SectionTitle title="Notes" />
              <KeyValue label="Instruction" value={selectedInvoice.instruction || '-'} />
              <KeyValue label="Notes" value={selectedInvoice.notes || '-'} />
            </Card>

            {selectedInvoice.customer ? (
              <Card>
                <SectionTitle title="Customer Record" />
                <KeyValue label={selectedInvoice.customer.name} value={selectedInvoice.customer.phone} />
                {selectedInvoice.customer.addresses[0] ? <KeyValue label="Primary address" value={selectedInvoice.customer.addresses[0].address} /> : null}
              </Card>
            ) : null}

            {selectedInvoice.order_note ? (
              <Card>
                <SectionTitle title="Order Note" />
                <KeyValue label="Products" value={selectedInvoice.order_note.product_list} />
                <KeyValue label="Paid" value={money(selectedInvoice.order_note.paid)} />
                <KeyValue label="Due" value={money(selectedInvoice.order_note.due)} />
              </Card>
            ) : null}

            <View style={stylesShared.rowWrap}>
              <Button label="Edit" onPress={() => openEdit(selectedInvoice)} />
              {isBooked(selectedInvoice) ? (
                <Button label="Refresh Status" variant="secondary" onPress={() => refreshTracking(selectedInvoice.id)} />
              ) : (
                <Button label="Book Courier" variant="secondary" onPress={() => openCourier(selectedInvoice)} />
              )}
              <Button label="Slip" variant="secondary" onPress={() => Linking.openURL(selectedInvoice.print_urls.packaging_slip)} />
              <Button label="Instruction" variant="secondary" onPress={() => Linking.openURL(selectedInvoice.print_urls.instruction_pdf)} />
              <Button label="Combined" variant="secondary" onPress={() => Linking.openURL(selectedInvoice.print_urls.combined_receipt)} />
              <Button label="Logo" variant="secondary" onPress={() => Linking.openURL(selectedInvoice.print_urls.logo_pdf)} />
              <Button label="Server Print" variant="secondary" onPress={() => directPrint(selectedInvoice.id, 'packaging-slip')} />
            </View>
          </>
        ) : null}
      </AppModal>

      <AppModal
        visible={courierModalVisible}
        title={courierInvoice ? `Book Courier • ${courierInvoice.invoice_id}` : 'Book Courier'}
        onClose={closeCourier}
      >
        {courierStep === 'choose' ? (
          <Card>
            <SectionTitle title="Choose a courier" />
            <Button label={courierBooking ? 'Booking…' : 'Steadfast'} onPress={submitSteadfast} disabled={courierBooking} />
            <Button
              label="Pathao"
              variant="secondary"
              onPress={() => {
                setCourierStep('pathao')
                loadPathaoCities()
              }}
            />
            <Button
              label="Carrybee"
              variant="secondary"
              onPress={() => {
                setCourierStep('carrybee')
                loadCarrybeeCities()
              }}
            />
          </Card>
        ) : null}

        {courierStep === 'pathao' ? (
          <Card>
            <SectionTitle title="Book with Pathao" />
            <SelectField
              label="City"
              placeholder="Select city"
              value={pathaoForm.city}
              options={pathaoCities}
              loading={pathaoLoading.cities}
              onSelect={selectPathaoCity}
            />
            <SelectField
              label="Zone"
              placeholder="Select zone"
              value={pathaoForm.zone}
              options={pathaoZones}
              loading={pathaoLoading.zones}
              disabled={!pathaoForm.city}
              onSelect={selectPathaoZone}
            />
            <SelectField
              label="Area (optional)"
              placeholder="Select area"
              value={pathaoForm.area}
              options={pathaoAreas}
              loading={pathaoLoading.areas}
              disabled={!pathaoForm.zone}
              onSelect={(option) => setPathaoForm((old) => ({ ...old, area: option }))}
            />
            <Input
              label="Weight (kg)"
              value={pathaoForm.weight}
              onChangeText={(value) => setPathaoForm((old) => ({ ...old, weight: value }))}
              keyboardType="numeric"
            />
            <Input
              label="Item description"
              value={pathaoForm.description}
              onChangeText={(value) => setPathaoForm((old) => ({ ...old, description: value }))}
              multiline
            />
            <View style={stylesShared.rowWrap}>
              <Button label="Back" variant="secondary" onPress={() => setCourierStep('choose')} />
              <Button label={courierBooking ? 'Booking…' : 'Confirm Pathao Booking'} onPress={submitPathao} disabled={courierBooking} />
            </View>
          </Card>
        ) : null}

        {courierStep === 'carrybee' ? (
          <Card>
            <SectionTitle title="Book with Carrybee" />
            <SelectField
              label="City"
              placeholder="Select city"
              value={carrybeeForm.city}
              options={carrybeeCities}
              loading={carrybeeLoading.cities}
              onSelect={selectCarrybeeCity}
            />
            <SelectField
              label="Zone"
              placeholder="Select zone"
              value={carrybeeForm.zone}
              options={carrybeeZones}
              loading={carrybeeLoading.zones}
              disabled={!carrybeeForm.city}
              onSelect={selectCarrybeeZone}
            />
            <SelectField
              label="Area (optional)"
              placeholder="Select area"
              value={carrybeeForm.area}
              options={carrybeeAreas}
              loading={carrybeeLoading.areas}
              disabled={!carrybeeForm.zone}
              onSelect={(option) => setCarrybeeForm((old) => ({ ...old, area: option }))}
            />
            <Input
              label="Weight (grams)"
              value={carrybeeForm.weight}
              onChangeText={(value) => setCarrybeeForm((old) => ({ ...old, weight: value }))}
              keyboardType="numeric"
            />
            <Input
              label="Item description"
              value={carrybeeForm.description}
              onChangeText={(value) => setCarrybeeForm((old) => ({ ...old, description: value }))}
              multiline
            />
            <View style={stylesShared.rowWrap}>
              <Button label="Back" variant="secondary" onPress={() => setCourierStep('choose')} />
              <Button label={courierBooking ? 'Booking…' : 'Confirm Carrybee Booking'} onPress={submitCarrybee} disabled={courierBooking} />
            </View>
          </Card>
        ) : null}
      </AppModal>
    </Screen>
  )
}

function ProductsModule({ token }: { token: string }) {
  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<Product[]>([])
  const [query, setQuery] = useState('')
  const [matches, setMatches] = useState<ProductVariant[]>([])

  const load = async () => {
    setLoading(true)
    try {
      const result = await apiRequest<{ data: Product[] }>('/products', { token })
      setItems(result.data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  const search = async () => {
    const result = await apiRequest<{ data: ProductVariant[] }>(`/products/search?q=${encodeURIComponent(query)}`, { token })
    setMatches(result.data)
  }

  return (
    <Screen title="Products" subtitle="Search by SKU, inspect variants, and track stock.">
      <Card>
        <Input label="Search SKU or product" value={query} onChangeText={setQuery} />
        <Button label="Find variant" variant="secondary" onPress={search} />
        {matches.length ? (
          matches.map((item) => <KeyValue key={item.id} label={item.label ?? item.sku ?? 'Variant'} value={`Stock ${item.stock} • Sale ${money(item.sale_price)}`} />)
        ) : null}
      </Card>

      {loading ? (
        <LoadingCard />
      ) : items.length ? (
        items.map((item) => (
          <Card key={item.id}>
            <KeyValue label={item.name} value={`Stock ${item.total_stock}`} />
            {item.variants.map((variant) => (
              <KeyValue
                key={variant.id}
                label={variant.variant_name || variant.sku || 'Default'}
                value={`SKU ${variant.sku ?? '-'} • ${variant.stock} pcs`}
              />
            ))}
          </Card>
        ))
      ) : (
        <EmptyState title="No products found" subtitle="Purchase imports or stock entries will populate this catalog." />
      )}
    </Screen>
  )
}

function ImportsModule({ token }: { token: string }) {
  const toast = useToast()
  const [loading, setLoading] = useState(true)
  const [items, setItems] = useState<PurchaseImport[]>([])
  const [selected, setSelected] = useState<PurchaseImport | null>(null)
  const [modalVisible, setModalVisible] = useState(false)

  const load = async () => {
    setLoading(true)
    try {
      const result = await apiRequest<{ data: PurchaseImport[] }>('/purchase-imports', { token })
      setItems(result.data)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
  }, [])

  const pickPdf = async () => {
    const result = await DocumentPicker.getDocumentAsync({
      type: 'application/pdf',
      copyToCacheDirectory: true,
    })

    if (result.canceled) {
      return
    }

    const asset = result.assets[0]
    const formData = new FormData()
    formData.append('pdf', {
      uri: asset.uri,
      name: asset.name,
      type: 'application/pdf',
    } as any)

    try {
      await apiRequest('/purchase-imports/extract', {
        token,
        method: 'POST',
        body: formData,
      })
      await load()
      toast.success('Import extracted', 'Supplier PDF processed successfully.')
    } catch (error) {
      toast.error('Upload failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const open = async (id: number) => {
    const result = await apiRequest<{ data: PurchaseImport }>(`/purchase-imports/${id}`, { token })
    setSelected(result.data)
    setModalVisible(true)
  }

  const confirmImport = async () => {
    if (!selected?.items) {
      return
    }

    try {
      await apiRequest(`/purchase-imports/${selected.id}/confirm`, {
        token,
        method: 'POST',
        body: { items: selected.items },
      })
      setModalVisible(false)
      await load()
      toast.success('Import confirmed', 'Stock updated successfully.')
    } catch (error) {
      toast.error('Confirm failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const updateItem = (index: number, patch: Partial<PurchaseImportItem>) => {
    setSelected((current) =>
      current
        ? {
            ...current,
            items: current.items?.map((item, itemIndex) => (itemIndex === index ? { ...item, ...patch } : item)),
          }
        : current,
    )
  }

  return (
    <Screen title="Purchase Imports" subtitle="Upload supplier invoices, review extraction, and confirm stock." right={<Button label="Upload PDF" onPress={pickPdf} />}>
      {loading ? (
        <LoadingCard />
      ) : items.length ? (
        items.map((item) => (
          <Card key={item.id}>
            <KeyValue label={item.original_filename} value={`${item.supplier ?? 'Unknown supplier'} • ${item.status}`} />
            <KeyValue label="Total" value={money(item.total_amount)} />
            <Button label="Open" variant="secondary" onPress={() => open(item.id)} />
          </Card>
        ))
      ) : (
        <EmptyState title="No imports yet" subtitle="Upload a PDF purchase invoice to extract stock items with Gemini." />
      )}

      <AppModal visible={modalVisible} title="Import Review" onClose={() => setModalVisible(false)}>
        {selected?.items?.map((item, index) => (
          <Card key={`${item.id}-${index}`}>
            <Input label="Product" value={item.product_name} onChangeText={(value) => updateItem(index, { product_name: value })} />
            <Input label="Variant" value={item.variant_name ?? ''} onChangeText={(value) => updateItem(index, { variant_name: value })} />
            <Input label="SKU" value={item.sku ?? ''} onChangeText={(value) => updateItem(index, { sku: value })} />
            <Input label="Quantity" value={String(item.quantity)} onChangeText={(value) => updateItem(index, { quantity: Number(value || 0) })} keyboardType="numeric" />
            <Input label="Unit cost" value={String(item.unit_cost)} onChangeText={(value) => updateItem(index, { unit_cost: Number(value || 0) })} keyboardType="numeric" />
            <Input label="Total cost" value={String(item.total_cost)} onChangeText={(value) => updateItem(index, { total_cost: Number(value || 0) })} keyboardType="numeric" />
          </Card>
        ))}
        {selected?.status !== 'confirmed' ? <Button label="Confirm Import" onPress={confirmImport} /> : null}
      </AppModal>
    </Screen>
  )
}

function SettingsModule({
  token,
  refreshUser,
  signOut,
}: {
  token: string
  refreshUser: () => Promise<void>
  signOut: () => Promise<void>
}) {
  const { mode, setMode } = useTheme()
  const toast = useToast()
  const [profile, setProfile] = useState({ name: '', email: '' })
  const [password, setPassword] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [whatsapp, setWhatsapp] = useState({ delivery_man_phone: '', delivery_man_message: '' })

  const load = async () => {
    const [profileResult, whatsappResult] = await Promise.all([
      apiRequest<{ data: { name: string; email: string } }>('/settings/profile', { token }),
      apiRequest<{ data: { delivery_man_phone: string; delivery_man_message: string } }>('/business-settings/whatsapp', { token }),
    ])

    setProfile({
      name: profileResult.data.name,
      email: profileResult.data.email,
    })
    setWhatsapp(whatsappResult.data)
  }

  useEffect(() => {
    load()
  }, [])

  const saveProfile = async () => {
    try {
      await apiRequest('/settings/profile', { token, method: 'PUT', body: profile })
      await refreshUser()
      toast.success('Profile updated', 'Saved successfully.')
    } catch (error) {
      toast.error('Profile failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const savePassword = async () => {
    try {
      await apiRequest('/settings/password', { token, method: 'PUT', body: password })
      setPassword({ current_password: '', password: '', password_confirmation: '' })
      toast.success('Password updated', 'Saved successfully.')
    } catch (error) {
      toast.error('Password failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  const saveWhatsapp = async () => {
    try {
      await apiRequest('/business-settings/whatsapp', { token, method: 'PUT', body: whatsapp })
      toast.success('WhatsApp updated', 'Saved successfully.')
    } catch (error) {
      toast.error('Settings failed', error instanceof Error ? error.message : 'Try again.')
    }
  }

  return (
    <Screen title="Settings" subtitle="Profile, password, delivery WhatsApp template, and session control.">
      <Card>
        <SectionTitle title="Appearance" />
        <View style={stylesShared.rowWrap}>
          <Button label={`System${mode === 'system' ? ' *' : ''}`} variant="secondary" onPress={() => setMode('system')} />
          <Button label={`Light${mode === 'light' ? ' *' : ''}`} variant="secondary" onPress={() => setMode('light')} />
          <Button label={`Dark${mode === 'dark' ? ' *' : ''}`} variant="secondary" onPress={() => setMode('dark')} />
        </View>
      </Card>

      <Card>
        <SectionTitle title="Profile" />
        <Input label="Name" value={profile.name} onChangeText={(value) => setProfile((old) => ({ ...old, name: value }))} />
        <Input label="Email" value={profile.email} onChangeText={(value) => setProfile((old) => ({ ...old, email: value }))} keyboardType="email-address" />
        <Button label="Save profile" onPress={saveProfile} />
      </Card>

      <Card>
        <SectionTitle title="Password" />
        <Input label="Current password" value={password.current_password} onChangeText={(value) => setPassword((old) => ({ ...old, current_password: value }))} secureTextEntry />
        <Input label="New password" value={password.password} onChangeText={(value) => setPassword((old) => ({ ...old, password: value }))} secureTextEntry />
        <Input label="Confirm password" value={password.password_confirmation} onChangeText={(value) => setPassword((old) => ({ ...old, password_confirmation: value }))} secureTextEntry />
        <Button label="Update password" onPress={savePassword} />
      </Card>

      <Card>
        <SectionTitle title="Delivery WhatsApp" />
        <Input label="Delivery phone" value={whatsapp.delivery_man_phone} onChangeText={(value) => setWhatsapp((old) => ({ ...old, delivery_man_phone: value }))} keyboardType="phone-pad" />
        <Input label="Message template" value={whatsapp.delivery_man_message} onChangeText={(value) => setWhatsapp((old) => ({ ...old, delivery_man_message: value }))} multiline />
        <Button label="Save WhatsApp settings" onPress={saveWhatsapp} />
      </Card>

      <Card>
        <SectionTitle title="Session" />
        <Button label="Sign out" variant="danger" onPress={signOut} />
      </Card>
    </Screen>
  )
}

const stylesShared = StyleSheet.create({
  row: { flexDirection: 'row', gap: 10 },
  rowWrap: { flexDirection: 'row', gap: 8, flexWrap: 'wrap' },
})

const createStyles = (colors: ThemeColors) =>
  StyleSheet.create({
    appShell: { flex: 1, backgroundColor: colors.bg },
    content: { flex: 1 },
    tabBar: {
      flexDirection: 'row',
      gap: 12,
      paddingHorizontal: 16,
      paddingTop: 12,
      paddingBottom: 20,
      backgroundColor: colors.bgElevated,
      borderTopWidth: 1,
      borderTopColor: colors.border,
      justifyContent: 'space-between',
    },
    menuButton: {
      flex: 1,
      paddingVertical: 10,
      paddingHorizontal: 12,
      borderRadius: 18,
      backgroundColor: colors.bgMuted,
      borderWidth: 1,
      borderColor: colors.border,
      alignItems: 'center',
      gap: 4,
    },
    menuButtonActive: { backgroundColor: colors.brand },
    menuButtonCenter: {
      backgroundColor: colors.brand,
      borderColor: colors.brand,
    },
    menuLabel: { fontSize: 12, fontWeight: '700', color: colors.text },
    menuLabelActive: { color: colors.onBrand },
    overlay: {
      flex: 1,
      backgroundColor: 'rgba(0,0,0,0.32)',
      justifyContent: 'flex-end',
    },
    overlayRoot: {
      position: 'absolute',
      top: 0,
      left: 0,
      right: 0,
      bottom: 0,
      zIndex: 1000,
      elevation: 20,
    },
    overlayRow: {
      flex: 1,
      backgroundColor: 'rgba(0,0,0,0.24)',
      flexDirection: 'row',
      justifyContent: 'flex-end',
    },
    overlayFill: {
      flex: 1,
    },
    bottomSheet: {
      backgroundColor: colors.bgElevated,
      borderTopLeftRadius: 28,
      borderTopRightRadius: 28,
      padding: 20,
      gap: 14,
      borderTopWidth: 1,
      borderColor: colors.border,
    },
    drawerTitle: {
      fontSize: 22,
      fontWeight: '800',
      color: colors.textStrong,
    },
    drawerSubtitle: {
      color: colors.textMuted,
      lineHeight: 20,
      marginBottom: 4,
    },
    quickActionCard: {
      flexDirection: 'row',
      alignItems: 'flex-start',
      gap: 14,
      backgroundColor: colors.bgMuted,
      borderRadius: 18,
      borderWidth: 1,
      borderColor: colors.border,
      padding: 14,
    },
    quickActionIcon: {
      width: 42,
      height: 42,
      borderRadius: 14,
      backgroundColor: colors.brand,
      alignItems: 'center',
      justifyContent: 'center',
    },
    quickActionTitle: {
      color: colors.textStrong,
      fontWeight: '800',
      fontSize: 16,
      marginBottom: 4,
    },
    quickActionText: {
      color: colors.textMuted,
      lineHeight: 20,
    },
    sideDrawer: {
      width: '84%',
      maxWidth: 360,
      height: '100%',
      backgroundColor: colors.bgElevated,
      borderLeftWidth: 1,
      borderColor: colors.border,
      paddingTop: 56,
      paddingHorizontal: 16,
      gap: 10,
    },
    sideDrawerScroll: {
      flex: 1,
    },
    sideDrawerScrollContent: {
      gap: 10,
      paddingBottom: 28,
    },
    brandHeader: {
      flexDirection: 'row',
      alignItems: 'center',
      gap: 14,
      paddingVertical: 12,
      marginBottom: 10,
    },
    brandMark: {
      width: 48,
      height: 48,
      borderRadius: 16,
      overflow: 'hidden',
      backgroundColor: colors.bgMuted,
      borderWidth: 1,
      borderColor: colors.border,
    },
    brandFallback: {
      alignItems: 'center',
      justifyContent: 'center',
    },
    brandName: {
      color: colors.textStrong,
      fontWeight: '900',
      fontSize: 20,
    },
    brandCaption: {
      color: colors.textMuted,
      marginTop: 2,
    },
    sideItem: {
      flexDirection: 'row',
      gap: 12,
      padding: 12,
      borderRadius: 18,
      borderWidth: 1,
      borderColor: colors.border,
      backgroundColor: colors.bgMuted,
      alignItems: 'flex-start',
    },
    sideItemActive: {
      backgroundColor: colors.bg,
      borderColor: colors.brand,
    },
    sideItemIcon: {
      width: 40,
      height: 40,
      borderRadius: 14,
      backgroundColor: colors.bgElevated,
      borderWidth: 1,
      borderColor: colors.border,
      alignItems: 'center',
      justifyContent: 'center',
    },
    sideItemIconActive: {
      backgroundColor: colors.brand,
      borderColor: colors.brand,
    },
    sideItemTitle: {
      color: colors.textStrong,
      fontWeight: '800',
      fontSize: 15,
      marginBottom: 2,
    },
    sideItemText: {
      color: colors.textMuted,
      lineHeight: 18,
      fontSize: 13,
    },
  })

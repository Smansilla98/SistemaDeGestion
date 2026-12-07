export type ApiUser = {
  id: number;
  name: string;
  username: string;
  email?: string;
  role: string;
  /** Sucursal en la que se está operando (la elegida, o la propia). */
  restaurant_id: number | null;
  restaurant_name?: string | null;
  home_restaurant_id?: number | null;
  /** Sucursales que el usuario puede operar. Más de una = puede elegir. */
  branches?: Branch[];
  /** true hasta que el usuario elige sucursal en esta sesión. */
  requires_branch_selection?: boolean;
  is_active: boolean;
  permissions?: string[];
  /** Licencia vendible por restaurante. Ausente = todo habilitado. */
  modules?: Record<string, boolean>;
};

export type Branch = {
  id: number;
  name: string;
  address?: string | null;
  is_main?: boolean;
};

export type AuthPayload = {
  access_token: string;
  token_type: string;
  expires_in: number;
  refresh_token?: string;
  refresh_expires_in?: number;
  user: ApiUser;
};

export type TableRow = {
  id: number;
  number: string;
  status: string;
  capacity?: number;
  sector?: string | null;
  sector_id?: number | null;
  current_session_id?: number | null;
  current_order_id?: number | null;
  waiter?: string | null;
};

export type TableDetail = {
  table: TableRow;
  orders: OrderRow[];
  receipt?: {
    subtotal?: number;
    discount?: number;
    total?: number;
    items_count?: number;
    [key: string]: unknown;
  } | null;
};

export type TableCierre = {
  table: { id: number; number: number };
  orders: { id: number; number: string; total: number; items_count: number; closed_at: string | null }[];
  total: number;
};

export type TableCuenta = {
  table: { id: number; number: number; sector: string | null };
  items: { product_id: number | null; product_name: string | null; quantity: number; unit_price: number; subtotal: number }[];
  subtotal: number;
  discount: number;
  total: number;
  payments: { payment_method: string | null; amount: number }[];
};

export type ProductRow = {
  id: number;
  name: string;
  price: number | string;
  type?: string;
  is_active?: boolean;
  category_id?: number | null;
  description?: string | null;
  has_stock?: boolean;
  stock_minimum?: number;
  current_stock?: number;
  unit?: string | null;
  cost_price?: number | string | null;
  supplier_id?: number | null;
  /** Variantes que definen el precio (ej. sabores de pizza). Si hay, se elige una al pedir. */
  variants?: ProductVariant[];
};

export type PricingRow = {
  id: number;
  name: string;
  category: string | null;
  cost_price: number | null;
  price: number;
  profit_margin: number | null;
};

export type ProductVariant = {
  id: number;
  name: string;
  price: number;
};

export type TableSort = 'number' | 'status' | 'capacity';

export type StockResetPreview = {
  active_orders: number;
  active_orders_total_cents: number;
  open_sessions: number;
  busy_tables: number;
  confirmation: string;
  products: Array<{
    id: number;
    name: string;
    type: string;
    unit?: string | null;
    current_stock: number;
  }>;
  history: StockResetResult[];
};

export type StockResetResult = {
  id: number;
  created_at?: string;
  user?: string | null;
  orders_cancelled: number;
  orders_cancelled_total: number;
  sessions_closed: number;
  tables_freed: number;
  products_adjusted: number;
  notes?: string | null;
};

export type OrderItem = {
  id: number;
  name?: string;
  product_name?: string;
  product?: { name?: string; id?: number };
  quantity: number;
  status?: string;
  unit_price?: number | string;
  observations?: string | null;
};

export type OrderRow = {
  id: number;
  number: string;
  status: string;
  /** Control de concurrencia: se reenvía en cada guardado; el servidor responde 409 si quedó vieja. */
  lock_version?: number;
  total?: number | string;
  subtotal?: number | string;
  discount?: number | string;
  observations?: string | null;
  table_id?: number | null;
  table?: { number?: string; id?: number } | string | null;
  items?: OrderItem[];
};

export type ContactRow = {
  id: number;
  name: string;
  alias: string | null;
  kind: string;
  kind_label: string;
  email: string | null;
  phone: string | null;
  document: string | null;
  birth_date: string | null;
  notes: string | null;
  accepts_marketing: boolean;
  is_active: boolean;
  tags: string[];
  groups: { id: number; name: string }[];
};

export type ContactInput = Omit<ContactRow, 'id' | 'kind_label' | 'groups'> & { group_ids?: number[] };

export type StockConteoRow = {
  id: number;
  name: string;
  category: string | null;
  actual: number;
};

export type StockRow = {
  id: number;
  name: string;
  type?: string;
  current_stock: number;
  stock_minimum: number;
  is_low_stock: boolean;
  unit?: string | null;
};

export type StockMovementRow = {
  id: number;
  type: string;
  quantity: number;
  previous_stock?: number;
  new_stock?: number;
  reason?: string | null;
  reference?: string | null;
  product?: string;
  product_id?: number;
  user?: string;
  created_at?: string;
  purchase?: {
    supplier_id?: number | null;
    supplier?: string | null;
    unit_cost?: number | null;
    total_cost?: number | null;
    purchase_date?: string | null;
    invoice_number?: string | null;
  } | null;
};

export type DiscountTypeRow = {
  id: number;
  name: string;
  percentage: number | string;
  description?: string | null;
  is_active?: boolean;
};

export type CatalogCategory = {
  id: number;
  name: string;
  description?: string | null;
  display_order?: number | null;
  is_active?: boolean;
};

export type CatalogSector = {
  id: number;
  name: string;
  description?: string | null;
  is_active?: boolean;
};

export type ClientRow = {
  id: number;
  name: string;
  phone?: string | null;
  email?: string | null;
  notes?: string | null;
};

export type PaymentMethodConfig = {
  id?: number;
  type: 'EFECTIVO' | 'DEBITO' | 'CREDITO' | 'TRANSFERENCIA' | 'QR';
  label: string;
  is_active: boolean;
  alias?: string | null;
  cvu?: string | null;
  cbu?: string | null;
  account_holder?: string | null;
  cuit?: string | null;
  qr_image_url?: string | null;
  instructions?: string | null;
};

export type CashSessionRow = {
  id: number;
  status: string;
  register?: string | null;
  user?: string | null;
  initial_amount: number;
  final_amount?: number | null;
  opened_at?: string | null;
  closed_at?: string | null;
};

export type CashSessionDetail = {
  session: Record<string, unknown>;
  sales_total: number;
  ingresos: number;
  egresos: number;
  expected_amount: number;
  payment_breakdown?: Record<string, number>;
  payments: Array<{
    id: number;
    amount: number;
    payment_method: string;
    order_number?: string | null;
    table?: string | null;
    created_at?: string | null;
  }>;
  movements: Array<{
    id: number;
    type: string;
    amount: number;
    description?: string | null;
    reference?: string | null;
    user_id?: number | null;
    can_delete?: boolean;
    created_at?: string | null;
  }>;
  sales_detail?: Array<{
    id: number;
    number?: string | null;
    total: number;
    customer_name?: string | null;
    table?: string | number | null;
    user?: string | null;
    created_at?: string | null;
    items: Array<{
      id: number;
      product?: string | null;
      product_id?: number;
      quantity: number;
      unit_price: number;
      subtotal: number;
      has_stock?: boolean;
    }>;
  }>;
};

export type SalesReport = {
  date_from: string;
  date_to: string;
  total_sales: number;
  total_orders: number;
  sales_by_day: Array<{ day: string; total: number; count: number }>;
  sales_by_method: Array<{ payment_method: string; total: number }>;
};

export type ProductsReport = {
  date_from: string;
  date_to: string;
  top_products: Array<{
    id: number;
    name: string;
    total_quantity: number;
    total_revenue: number;
  }>;
};

export type StaffReport = {
  date_from: string;
  date_to: string;
  sales_by_staff: Array<{
    id: number;
    name: string;
    total_orders: number;
    total_sales: number;
  }>;
};

export type LayoutTable = {
  id: number;
  number: string;
  status: string;
  capacity?: number;
  position_x: number;
  position_y: number;
  waiter?: string | null;
  current_order_id?: number | null;
};

export type TableLayoutPayload = {
  sector_id: number | null;
  sectors: Array<{ id: number; name: string }>;
  tables: LayoutTable[];
  fixtures?: unknown[];
  canvas: { width: number; height: number };
};

export type EventRow = {
  id: number;
  name: string;
  date?: string;
  time?: string | null;
  status?: string;
  description?: string | null;
  expected_attendance?: number | null;
};

export type RecurringRow = {
  id: number;
  name: string;
  description?: string | null;
  day_of_week: string;
  start_time: string;
  end_time?: string | null;
  expected_attendance?: number | null;
  start_date?: string | null;
  end_date?: string | null;
  is_active?: boolean;
};

export type ExpenseRow = {
  id: number;
  name: string;
  type?: string;
  category?: string;
  amount?: number | string;
  frequency?: string;
  is_active?: boolean;
  description?: string | null;
  due_day?: number | null;
  start_date?: string;
  end_date?: string | null;
};

export type NotificationRow = {
  id: string;
  type: string;
  data?: Record<string, unknown>;
  read_at?: string | null;
  created_at?: string | null;
};

export type DashboardPayload = {
  role: string;
  operational: {
    mesas_libres: number;
    mesas_ocupadas: number;
    total_tables: number;
    pedidos_pendientes: number;
    ventas_sesion: number;
    tiene_sesion_abierta: boolean;
    low_stock_products: number;
  };
  management: {
    low_stock_products: number;
    stock_ok_products: number;
    open_cash_sessions: number;
    open_cash_session_labels?: string[];
    ventas_hoy: number;
    ventas_sesion: number;
    tiene_sesion_abierta?: boolean;
    pedidos_pendientes: number;
    recent_stock_movements?: StockMovementRow[];
  } | null;
  insights?: {
    recent_orders: Array<{
      id: number;
      number: string;
      status: string;
      total: number;
      table?: string;
      waiter?: string;
    }>;
    top_products: Array<{ name: string; total_quantity: number }>;
    low_stock_list: Array<{
      id: number;
      name: string;
      current_stock: number;
      stock_minimum: number;
    }>;
    out_of_stock_list: Array<{ id: number; name: string }>;
    sales_by_waiter: Array<{ name: string; total_sales: number; payment_count: number }>;
    income_by_method: Array<{ payment_method: string; total: number }>;
    active_tables: Array<{ id: number; number: string; sector?: string; waiter?: string }>;
    today_orders: number;
  } | null;
};

/** Espacio cultural: agenda y talleres (GET /agenda, /workshops). */
export type AgendaItem = {
  time: string | null;
  kind: string;
  type: string;
  title: string;
  detail: string | null;
  cancelled: boolean;
  category: string | null;
  color: string | null;
};

export type AgendaDay = { date: string; items: AgendaItem[] };

export type AgendaPayload = { from: string; to: string; days: AgendaDay[] };

export type WorkshopRow = {
  id: number;
  name: string;
  status: string;
  room: string | null;
  teacher: string | null;
  schedules: string[];
  capacity: number | null;
  active_count: number;
};

export type WorkshopSessionRow = {
  id: number;
  date: string;
  start: string;
  end: string;
  status: string;
  note: string | null;
  attendance_taken: boolean;
};

export type WorkshopDetail = WorkshopRow & { description: string | null; sessions: WorkshopSessionRow[] };

export type AttendanceSheet = {
  session: { id: number; date: string; start: string; status: string };
  statuses: Record<string, string>;
  students: { contact_id: number; name: string; status: string | null }[];
};

/** Inscripciones (GET /workshops/{id}/enrollments). */
export type WorkshopEnrollmentStatus = 'ACTIVA' | 'EN_ESPERA' | 'CANCELADA' | 'FINALIZADA';

export type WorkshopEnrollmentRow = {
  id: number;
  contact_id: number;
  name: string | null;
  phone: string | null;
  email: string | null;
  status: WorkshopEnrollmentStatus;
  status_label: string;
  waitlist_position: number | null;
  enrolled_at: string | null;
  note: string | null;
};

export type WorkshopEnrollmentsPayload = {
  capacity: number | null;
  active_count: number;
  enrollments: WorkshopEnrollmentRow[];
};

/** Contacto que se puede inscribir (GET /workshops/{id}/contacts). */
export type WorkshopContactOption = { id: number; name: string; kind: string };

/** Respuesta de POST /workshops/{id}/enrollments (201). */
export type WorkshopEnrollResult = WorkshopEnrollmentRow & { message: string };

/** Respuesta de POST /workshops/{id}/enrollments/{enrollment}/cancel. */
export type WorkshopCancelResult = WorkshopEnrollmentRow & { promoted: string | null };

/** Respuesta de POST /workshops/{id}/sessions/generate. */
export type WorkshopGenerateResult = { created: number };
export type FormSourceRow = {
  id: number;
  name: string;
  target: string;
  target_label: string;
  sheet_url: string | null;
  is_active: boolean;
  auto_sync: boolean;
  last_synced_at: string | null;
  last_error: string | null;
  pending_count: number;
  imported_count: number;
  error_count: number;
};

export type FormRowStatus = 'IMPORTADA' | 'ERROR' | 'OMITIDA';

export type FormResponseRow = {
  id: number;
  status: FormRowStatus;
  message: string | null;
  contact_id: number | null;
  data: Record<string, string>;
};

export type FormSourceDetail = {
  source: FormSourceRow;
  counts: Partial<Record<FormRowStatus, number>>;
  rows: FormResponseRow[];
  rows_meta: { current_page: number; last_page: number; per_page: number; total: number };
};

export type FormSyncResult = {
  imported: number;
  errors: number;
  skipped: number;
  source: FormSourceRow;
};

/** Evaluación de un taller (GET /workshops/{id}/evaluations). */
export type WorkshopEvaluationRow = {
  id: number;
  contact_id: number;
  contact_name: string | null;
  title: string;
  grade: string | null;
  comment: string | null;
  evaluated_on: string | null;
};

export type WorkshopEvaluationInput = {
  contact_id?: number;
  title: string;
  grade?: string | null;
  comment?: string | null;
  evaluated_on: string;
};

/** Pedido rápido activo (sin mesa, todavía no cerrado). */
export type QuickOrderRow = {
  id: number;
  number: string | null;
  customer_name: string | null;
  status: string;
  total: number;
  items_count: number;
  created_at: string | null;
};

export type QuickOrdersPayload = {
  caja_abierta: { id: number } | null;
  pedidos: QuickOrderRow[];
};

/** Respuesta de POST /quick-orders (201). */
export type QuickSaleResult = {
  order_id: number;
  number: string | null;
  total: number;
  total_paid: number;
  change: number;
};

/** Emisión de Conur TV asignada al operador logueado (GET /radio/mi-agenda). */
export type RadioAgendaEmision = {
  id: number;
  date: string;
  start: string;
  end: string;
  program: string;
  host: string | null;
  status: string;
  cancelled: boolean;
  operators: string[];
  /** Compañeros de turno (sin el propio operador). */
  companeros: string[];
  notes: string | null;
};

/** Ventana semanal en la que el operador puede trabajar. */
export type RadioAgendaDisponibilidad = {
  weekday: number;
  dia: string;
  desde: string;
  hasta: string;
};

export type RadioAgendaPrograma = {
  id: number;
  name: string;
  host: string | null;
  duration_minutes: number;
};

export type RadioAgendaPayload = {
  operador: { id: number; name: string } | null;
  emisiones: RadioAgendaEmision[];
  disponibilidad: RadioAgendaDisponibilidad[];
  programas: RadioAgendaPrograma[];
};

/** Aviso a un operador (push + bandeja). */
export type RadioAviso = {
  id: number;
  title: string;
  message: string;
  url: string | null;
  trigger: string;
  read: boolean;
  created_at: string | null;
};

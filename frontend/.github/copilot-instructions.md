# Copilot Instructions: Sistem Layanan Internal Terpadu (Frontend)

## Purpose
This file guides AI agents on the essential knowledge and conventions needed to be productive in this React + TypeScript + Vite ticketing system codebase.

## Big Picture
- **Project**: Internal IT service ticket management system for BPS NTB (Badan Pusat Statistik Nusa Tenggara Barat)
- **Architecture**: React + TypeScript + Vite SPA (Single Page App) with Vite dev server on port 3000
- **Data strategy**: API-first (backend at `http://localhost:8000/api`) with optional local mock mode (`VITE_ENABLE_MOCK=true`)
- **Styling**: Tailwind CSS 4.x via `@tailwindcss/vite` plugin; component primitives from Radix UI
- **Directory structure**:
  - `src/components`: Page/feature components (kebab-case like `login-page.tsx`, `ticket-detail.tsx`)
  - `src/components/ui`: Reusable Radix UI primitives (buttons, dialogs, forms, etc.)
  - `src/lib`: Helper modules (`api.ts` for HTTP calls, `storage.ts` for data caching/localStorage, `demo-data.ts` for test fixtures)
  - `src/types/index.ts`: Canonical domain types (User, Ticket, WorkOrder, Category, etc.)
  - `src/styles`: Global CSS and Tailwind config

## Key Commands
- `npm run dev`: Start Vite dev server (auto-opens `http://localhost:3000`)
- `npm run build`: Run `tsc -b` (type check) then `vite build` (output to `build/` dir)
- `npm run lint`: Run ESLint
- `npm run preview`: Preview production build locally

## Development Setup & Environment

### Running the App
1. **Development mode**: `npm run dev` starts the Vite dev server on port 3000
2. **Backend requirement**: The app expects a backend API at `http://localhost:8000/api` (hardcoded in `src/lib/api.ts`)
3. **Mock mode alternative**: If no backend is available, set `VITE_ENABLE_MOCK=true` to use demo data from localStorage
   - Example: `$env:VITE_ENABLE_MOCK='true'; npm run dev` (PowerShell on Windows)

### API Integration
- **HTTP client**: `axios` (see `src/lib/api.ts`)
- **Base URL**: `http://localhost:8000/api` (configured in `api.ts`)
- **Authentication**: Cookie/session-based (`withCredentials: true`)
- **Token support**: Optional Bearer token from localStorage (key: `'token'`)
- **Data caching**: `src/lib/storage.ts` provides sync getters (tickets, categories, inventory, etc.) backed by API or localStorage

## Critical Patterns & Conventions

### 1. API Usage
Use the centralized `api` client from `src/lib/api.ts`:
```typescript
import api from '@/lib/api';

// All calls include base URL (`/api`) and cookies
api.get('/tickets')  // GET /api/tickets
api.post('/tickets', { title: 'New' })
api.put(`/tickets/${id}`, updated)
api.patch(`/tickets/${id}`, partial)
api.delete(`/tickets/${id}`)
```
- Avoid direct `fetch()` calls; use the `api` client for consistency
- Error handling: Axios throws on non-2xx status. Wrap in `try/catch` and check `err.response.status`

### 2. Data Management & Storage
- **In API mode** (`VITE_ENABLE_MOCK=false`): Call `loadDataFromApiOnce()` on app init to populate in-memory cache; getters are synchronous
- **In mock mode** (`VITE_ENABLE_MOCK=true`): Data is persisted to localStorage; demo accounts are auto-seeded via `seedDemoData()`
- **Usage**: Always use storage helpers (`getTickets()`, `saveTickets()`, etc.) to abstract API vs localStorage
- **Sync interface**: Getters like `getTickets()` return immediately (no async)

### 3. Type Definitions
- All types live in `src/types/index.ts` (User, Ticket, WorkOrder, Category, etc.)
- Update this file when adding new fields to domain objects
- Key types to know:
  - `UserRole`: 'super_admin' | 'admin_layanan' | 'admin_penyedia' | 'teknisi' | 'user'
  - `TicketType`: 'perbaikan' | 'zoom_meeting'
  - `TicketStatus`: 'submitted' | 'assigned' | 'in_progress' | 'on_hold' | 'resolved' | 'waiting_for_user' | 'closed' | etc.

### 4. Component Structure
- **Page components**: `src/components/my-tickets-view.tsx`, `ticket-detail.tsx`, etc. (FEATURE_NAME.tsx in kebab-case)
- **UI primitives**: `src/components/ui/button.tsx`, `card.tsx`, etc. (reusable Radix wraps)
- **Props interface**: Define typed interfaces for each component (e.g., `interface LoginPageProps { onLogin: (user: User) => void }`)
- **Styling**: Use Tailwind classes; no inline styles unless dynamic

### 5. Forms & Validation
- Use `react-hook-form` for form state and validation
- Pair with `react-day-picker` for date pickers
- Example pattern:
  ```typescript
  const form = useForm({ defaultValues: { title: '', description: '' } });
  const onSubmit = (data) => { /* handle */ };
  return <form onSubmit={form.handleSubmit(onSubmit)}>...</form>;
  ```

### 6. Multi-Role Support
- Users have `roles: UserRole[]` (multi-role)
- Active role is managed per user: `getActiveRole(userId)`, `setActiveRole(role, userId)`
- Components should check `currentUser.roles.includes(role)` to determine feature access
- Example users: `multirole1@bps-ntb.go.id` has both `admin_layanan` and `teknisi`

## Integration Points

### Backend API (Laravel Sanctum)
**Base URL**: `http://localhost:8000/api` (configured in `src/lib/api.ts`)
**Authentication**: Token-based (Bearer token from login response stored in localStorage)

**Available Endpoints** (from backend routes/api.php):
- `POST /register` - User registration
- `POST /login` - Login, returns `{ token, user, roles }`
- `POST /logout` - Logout
- `GET /user` - Get current logged-in user profile
- `GET /my-tickets` - List tickets for current user
- `POST /tickets/perbaikan` - Create repair ticket
- `GET /tickets/{id}` - Get ticket detail (with timeline, asset, workOrders)
- `POST /tickets/{id}/assign` - Admin assigns ticket to technician
- `POST /tickets/{id}/diagnose` - Technician diagnoses & requests sparepart/vendor
- `POST /tickets/{id}/complete` - Technician marks repair as complete

**Note**: Categories, Inventory, Zoom Bookings, and Work Orders endpoints are not yet implemented in backend. They currently use localStorage/mock data.

### Auth Flow
1. User submits credentials to `POST /login`
2. Backend returns `{ token, user, roles }`
3. Frontend stores token in localStorage (key: `'token'`)
4. API client (`src/lib/api.ts`) automatically includes `Authorization: Bearer {token}` header in all requests
5. Logout clears token and currentUser from localStorage

### Work Order Flow (Perbaikan Tickets)
1. Teknisi creates a Work Order (sparepart or vendor) for a ticket in `in_progress` status
2. Work Order is stored via `createWorkOrder()` and saved to storage
3. Status transitions: `requested` → `in_procurement` → `delivered` → `completed`
4. Completion triggers Kartu Kendali (asset maintenance record) creation/update

### Inventory & Sparepart Requests
- `InventoryItem` represents stocked spareparts (stock levels, location, condition)
- `SparepartRequest` is a request for items (pending → approved → in_procurement → ready → delivered)
- Admin Penyedia manages inventory and approves requests

## Environment & Configuration

### Build & Dev
- **Vite config** (`vite.config.ts`):
  - Alias: `@` → `src`
  - Dev port: 3000
  - Build output: `build/`
  - Plugins: React + Tailwind
- **TypeScript**:
  - Strict mode enabled
  - `tsconfig.app.json` for app code
  - `tsconfig.node.json` for build tooling
  - Run `tsc -b` to check before building

### Env Variables
- `VITE_ENABLE_MOCK`: Set to `'true'` to use demo data instead of API
- `VITE_API`: (Not currently used; base URL is hardcoded in `api.ts`)

## Code Examples

### Fetching Tickets
```typescript
import { getTickets } from '@/lib/storage';

const tickets = getTickets(); // Synchronous; backed by cache or localStorage
```

### Creating a Ticket
```typescript
import { getTickets, saveTickets } from '@/lib/storage';
import { generateTicketNumber } from '@/lib/storage';

const newTicket: Ticket = {
  id: `ticket-${Date.now()}`,
  ticketNumber: generateTicketNumber('perbaikan'),
  type: 'perbaikan',
  title: 'Monitor tidak menyala',
  status: 'submitted',
  priority: 'P1',
  userId: currentUser.id,
  createdAt: new Date().toISOString(),
  updatedAt: new Date().toISOString(),
  timeline: [],
  data: {},
};

const all = getTickets();
all.push(newTicket);
saveTickets(all);
```

### Calling the API Directly
```typescript
import api from '@/lib/api';

try {
  const response = await api.post('/tickets', ticketData);
  console.log(response.data);
} catch (err) {
  console.error('Failed:', err.response?.status, err.response?.data);
}
```

### Using Mock Mode for Testing
```bash
# PowerShell
$env:VITE_ENABLE_MOCK='true'; npm run dev

# Or create .env.local
VITE_ENABLE_MOCK=true
```
Then log in with demo accounts (e.g., `superadmin@bps-ntb.go.id` / `demo123`)

## Known Issues & Limitations

### Router Not Wrapped
- **Issue**: `LoginPage` uses `useNavigate()` from React Router, but the app doesn't wrap components in `<BrowserRouter>`
- **Current state**: App uses conditional rendering (if `currentUser`) instead of routing; React Router hooks break
- **Fix**: Either remove React Router hooks from `LoginPage` or wrap the app in `BrowserRouter`

### Backend Dependency
- The app requires a backend at `http://localhost:8000/api` unless mock mode is enabled
- Without both, you'll see 404 errors on API calls and a warning that "initial API data" failed to load

## Common Workflows

### Setting up for local development
```bash
# 1. Install deps
npm install

# 2a. If you have a backend running on port 8000
npm run dev

# 2b. If no backend, use mock mode
$env:VITE_ENABLE_MOCK='true'; npm run dev

# 3. Open browser to http://localhost:3000
```

### Building for production
```bash
npm run build   # Outputs to build/
npm run preview # Preview build locally on port 4173
```

### Linting
```bash
npm run lint    # Check for errors
# No auto-fix; manually correct issues
```

## Files to Review First
When making changes to a feature:
1. **Type changes**: Update `src/types/index.ts` first
2. **API changes**: Check `src/lib/api.ts` for how requests are made
3. **Storage/cache**: Check `src/lib/storage.ts` for getter/setter patterns
4. **Component location**: Check `src/components/` for similar features
5. **Styling**: Inspect `src/styles/globals.css` and existing components for Tailwind patterns

## What NOT to Change Without Discussion
- `src/lib/api.ts`: HTTP client config (base URL, credentials, auth header setup)
- `src/types/index.ts` semantics: These are the source of truth for the domain model
- `tsconfig.app.json`: TypeScript config for app code
- Vite config: Path aliases and dev server port affect the whole build

---

**Last updated**: November 18, 2025  
**Codebase**: React 19.2, TypeScript 5.9, Vite 7.2, Tailwind 4.x, Radix UI

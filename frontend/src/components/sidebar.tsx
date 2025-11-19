import React from 'react';
import {
  LayoutDashboard,
  TicketIcon,
  Wrench,
  Video,
  Users,
  BarChart3,
  FolderKanban,
} from 'lucide-react';
import type { User, UserRole } from '../types';
import type { ViewType } from './main-layout';
import { getTickets, getActiveRole, getWorkOrders } from '../lib/storage';

interface MenuItem {
  id: ViewType;
  label: string;
  icon: React.ElementType;
  badge?: number;
  roles: string[];
}

interface SidebarNavProps {
  currentUser: User;
  currentView: ViewType;
  onNavigate: (view: ViewType) => void;
}

export const SidebarNav: React.FC<SidebarNavProps> = ({
  currentUser,
  currentView,
  onNavigate,
}) => {
  const activeRole = getActiveRole(currentUser.id) || currentUser.role;
  const menuItems = getMenuItemsForRole(activeRole, currentUser);

  const getRoleLabel = (role: UserRole) => {
    switch (role) {
      case 'super_admin': return 'Super Admin';
      case 'admin_layanan': return 'Admin Layanan';
      case 'admin_penyedia': return 'Admin Penyedia';
      case 'teknisi': return 'Teknisi';
      case 'user': return 'Pegawai';
      default: return role;
    }
  };

  // Safely get role label with fallback
  const roleLabel = getRoleLabel((activeRole as UserRole) || 'user');
  const roleAbbrev = roleLabel ? roleLabel.substring(0, 2).toUpperCase() : 'UN';

  return (
    <aside className="w-64 bg-white border-r border-gray-200 flex flex-col h-full shadow-sm">
      {/* Header */}
      <div className="p-4 border-b border-gray-200">
        <div className="flex items-center gap-3">
          <div className="h-10 w-10 rounded-lg bg-gradient-to-br from-blue-500 to-blue-600 text-white flex items-center justify-center text-xs font-bold shadow-md">
            BPS
          </div>
          <div className="flex flex-col">
            <span className="font-bold text-sm text-gray-900">Sistem Tiket</span>
            <span className="text-xs text-gray-500">NTB</span>
          </div>
        </div>
      </div>

      {/* Menu Content */}
      <nav className="flex-1 overflow-y-auto px-3 py-4">
        <div className="space-y-1">
          <p className="text-xs font-semibold text-gray-600 px-3 py-2 uppercase tracking-wider">Menu Utama</p>
          
          {menuItems.map(item => {
            const Icon = item.icon;
            const isActive = currentView === item.id;
            
            return (
              <button
                key={item.id}
                onClick={() => onNavigate(item.id)}
                className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-200 ${
                  isActive
                    ? 'bg-blue-100 text-blue-700 shadow-sm'
                    : 'text-gray-700 hover:bg-gray-100'
                }`}
              >
                <Icon className="h-5 w-5 flex-shrink-0" />
                <span className="flex-1 text-left truncate">{item.label}</span>
                {item.badge !== undefined && item.badge > 0 && (
                  <span className="inline-flex items-center justify-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">
                    {item.badge}
                  </span>
                )}
              </button>
            );
          })}
        </div>
      </nav>

      {/* Footer */}
      <div className="border-t border-gray-200 p-4 bg-gray-50">
        <p className="text-xs text-gray-600 font-semibold mb-3 uppercase tracking-wider">Peran Aktif</p>
        <div className="px-3 py-2 rounded-lg bg-white border border-gray-200 text-center">
          <p className="text-sm font-semibold text-gray-900">
            {roleLabel}
          </p>
          <p className="text-xs text-gray-500 mt-0.5">
            ({roleAbbrev})
          </p>
        </div>
      </div>
    </aside>
  );
};

const getMenuItemsForRole = (role: string, currentUser: User): MenuItem[] => {
  const tickets = getTickets();
  const workOrders = getWorkOrders();

  // Ensure role is valid, default to 'user'
  const validRole = role && typeof role === 'string' ? role : 'user';

  // Calculate badges
  const pendingTicketsCount = tickets.filter(t => {
    if (validRole === 'admin_layanan') {
      return t.status === 'menunggu_review';
    }
    if (validRole === 'admin_penyedia') {
      return false;
    }
    if (validRole === 'teknisi') {
      return t.assignedTo === currentUser.id && ['ditugaskan', 'diterima_teknisi'].includes(t.status);
    }
    return false;
  }).length;

  const myTicketsCount = tickets.filter(t => t.userId === currentUser.id).length;
  
  // Work order counts by role
  let workOrdersCount = 0;
  if (validRole === 'teknisi') {
    workOrdersCount = workOrders.filter(w => 
      w.createdBy === currentUser.id && 
      ['requested', 'in_procurement'].includes(w.status)
    ).length;
  } else if (validRole === 'admin_penyedia') {
    workOrdersCount = workOrders.filter(w => 
      ['requested', 'in_procurement'].includes(w.status)
    ).length;
  }

  // Define menu items based on roles
  const menuItems: MenuItem[] = [
    {
      id: 'dashboard',
      label: 'Dashboard',
      icon: LayoutDashboard,
      roles: ['super_admin', 'admin_layanan', 'admin_penyedia', 'teknisi', 'user'],
    },
    {
      id: 'create-ticket-perbaikan',
      label: 'Perbaikan Barang',
      icon: Wrench,
      roles: ['user'],
    },
    {
      id: 'zoom-booking',
      label: 'Booking Zoom',
      icon: Video,
      roles: ['user'],
    },
    {
      id: 'my-tickets',
      label: 'Tiket Saya',
      icon: TicketIcon,
      badge: myTicketsCount,
      roles: ['user', 'teknisi'],
    },
    {
      id: 'tickets',
      label: 'Kelola Tiket',
      icon: TicketIcon,
      badge: pendingTicketsCount,
      roles: ['super_admin', 'admin_layanan', 'admin_penyedia'],
    },
    {
      id: 'zoom-management',
      label: 'Kelola Zoom',
      icon: Video,
      roles: ['admin_layanan', 'super_admin'],
    },
    {
      id: 'work-orders',
      label: 'Work Order',
      icon: FolderKanban,
      badge: workOrdersCount,
      roles: ['admin_penyedia', 'teknisi'],
    },
    {
      id: 'users',
      label: 'User Management',
      icon: Users,
      roles: ['super_admin'],
    },
    {
      id: 'reports',
      label: 'Laporan dan Kartu Kendali',
      icon: BarChart3,
      roles: ['super_admin', 'admin_penyedia'],
    },
  ];

  // Filter menu items based on user role
  const filtered = menuItems.filter(item =>
    item.roles.includes(validRole)
  );
  
  // Always return at least Dashboard
  return filtered.length > 0 ? filtered : [menuItems[0]];
};
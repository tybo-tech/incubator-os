import { Component, Output, EventEmitter, OnInit, HostListener, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink, RouterLinkActive, Router } from '@angular/router';
import { AuthService } from '../../auth/auth.service';
import { ActivityLogStateService } from '../../services/activity-log-state.service';
import { AppIconComponent, AppIconName } from '../../shared/components/app-icon/app-icon';

const SIDEBAR_COLLAPSED_KEY = 'sidebar-collapsed';

interface NavItem {
  icon: AppIconName;
  label: string;
  route: string;
  badge?: string;
}

@Component({
  selector: 'app-nav',
  imports: [CommonModule, RouterLink, RouterLinkActive, AppIconComponent],
  templateUrl: './nav.component.html',
  styleUrl: './nav.component.scss'
})
export class NavComponent implements OnInit {
  @Output() onQuickTaskClick = new EventEmitter<void>();

  isCollapsed = false;

  private logSvc = inject(ActivityLogStateService);

  readonly userInitials = (): string => {
    const user = this.auth.currentUser();
    const name = (user?.full_name || user?.username || 'User').trim();
    return name
      .split(/\s+/)
      .slice(0, 2)
      .map(part => part.charAt(0).toUpperCase())
      .join('');
  };

  constructor(public auth: AuthService, private router: Router) {}

  navItems: NavItem[] = [
    { icon: 'squares-2x2', label: 'Overview', route: '/' },
    { icon: 'banknotes', label: 'Grant Funding', route: '/admin/grant-funding' },
    { icon: 'building-office', label: 'All Companies', route: '/companies' },
    { icon: 'clipboard-document-check', label: 'Tasks', route: '/tasks' },
    { icon: 'calendar-days', label: 'Calendar', route: '/calendar' },
    { icon: 'identification', label: 'Visitors', route: '/visitors' },
    { icon: 'factory', label: 'Industries', route: '/industries' },
    { icon: 'users', label: 'Users', route: '/users' },
    { icon: 'clipboard-document-list', label: 'Form Templates', route: '/admin/form-templates' },
    { icon: 'rectangle-group', label: 'Project Management', route: '/projects' },
    { icon: 'arrow-path', label: 'Activity Log', route: '/activity-log' },
    { icon: 'cog-6-tooth', label: 'Settings', route: '/admin/settings' },
    { icon: 'wrench-screwdriver', label: 'Tools', route: '/admin/tools' },
  ];

  ngOnInit() {
    const stored = localStorage.getItem(SIDEBAR_COLLAPSED_KEY);
    if (stored !== null) {
      this.isCollapsed = stored === 'true';
    } else {
      // Auto-collapse on tablet screens (768px–1023px) by default
      this.isCollapsed = window.innerWidth < 1024;
    }
  }

  @HostListener('window:resize', ['$event'])
  onResize(event: Event) {
    const width = (event.target as Window).innerWidth;
    // If no explicit preference stored, auto-collapse below 1024px
    if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === null) {
      this.isCollapsed = width < 1024;
    }
  }

  toggleCollapse() {
    this.isCollapsed = !this.isCollapsed;
    localStorage.setItem(SIDEBAR_COLLAPSED_KEY, String(this.isCollapsed));
  }

  onNavAction(action: string) {
    switch (action) {
      case 'quickTask':
        this.onQuickTaskClick.emit();
        break;
      case 'logout':
        const user = this.auth.getUser();
        this.auth.logout();
        this.router.navigate(['/login']);
        if (user) {
          this.logSvc.log({ action: 'logout', user_id: user.id, user_name: user.full_name || user.username }).subscribe();
        }
        break;
    }
  }
}

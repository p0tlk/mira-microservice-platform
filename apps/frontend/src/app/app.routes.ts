import { Routes } from '@angular/router';

import { adminGuard, loginRedirectGuard, userGuard } from './auth/auth.guard';

export const routes: Routes = [
  {
    path: 'login',
    canActivate: [loginRedirectGuard],
    loadComponent: () => import('./auth/login.page').then((page) => page.LoginPage),
  },
  {
    path: 'scan',
    canActivate: [userGuard],
    loadComponent: () => import('./scan/scan.page').then((page) => page.ScanPage),
  },
  {
    path: 'reports/:uuid',
    canActivate: [userGuard],
    loadComponent: () =>
      import('./reports/report-detail.page').then((page) => page.ReportDetailPage),
  },
  {
    path: 'websites',
    canActivate: [userGuard],
    loadComponent: () =>
      import('./websites/website-list.page').then((page) => page.WebsiteListPage),
  },
  {
    path: 'websites/:uuid',
    canActivate: [userGuard],
    loadComponent: () =>
      import('./websites/website-detail.page').then((page) => page.WebsiteDetailPage),
  },
  {
    path: 'admin',
    canActivate: [adminGuard],
    loadComponent: () => import('./admin/admin.page').then((page) => page.AdminPage),
  },
  {
    path: 'forbidden',
    loadComponent: () => import('./auth/access-denied.page').then((page) => page.AccessDeniedPage),
  },
  {
    path: '',
    pathMatch: 'full',
    redirectTo: 'scan',
  },
  {
    path: '**',
    redirectTo: 'scan',
  },
];

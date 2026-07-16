import { TestBed } from '@angular/core/testing';
import {
  ActivatedRouteSnapshot,
  Router,
  RouterStateSnapshot,
  UrlTree,
  provideRouter,
} from '@angular/router';

import { AuthStore } from './auth.store';
import { adminGuard, userGuard } from './auth.guard';

describe('role guards', () => {
  const authStore = {
    isLoggedIn: vi.fn(() => true),
    isUser: vi.fn(() => true),
    isAdmin: vi.fn(() => false),
  };

  beforeEach(() => {
    authStore.isLoggedIn.mockReturnValue(true);
    authStore.isUser.mockReturnValue(true);
    authStore.isAdmin.mockReturnValue(false);
    TestBed.configureTestingModule({
      providers: [provideRouter([]), { provide: AuthStore, useValue: authStore }],
    });
  });

  it('allows identities with the user role onto scan routes', () => {
    expect(runGuard(userGuard, '/scan')).toBe(true);
  });

  it('redirects anonymous identities to login with their return URL', () => {
    authStore.isLoggedIn.mockReturnValue(false);

    expect(serialized(runGuard(userGuard, '/reports/report-1'))).toBe(
      '/login?returnUrl=%2Freports%2Freport-1',
    );
  });

  it('redirects non-admin users away from the admin route', () => {
    expect(serialized(runGuard(adminGuard, '/admin'))).toBe('/forbidden?returnUrl=%2Fadmin');
  });

  function runGuard(guard: typeof userGuard, url: string): boolean | UrlTree {
    return TestBed.runInInjectionContext(() =>
      guard({} as ActivatedRouteSnapshot, { url } as RouterStateSnapshot),
    ) as boolean | UrlTree;
  }

  function serialized(result: boolean | UrlTree): string {
    expect(result).toBeInstanceOf(UrlTree);
    return TestBed.inject(Router).serializeUrl(result as UrlTree);
  }
});

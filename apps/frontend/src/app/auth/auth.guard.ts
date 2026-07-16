import { inject } from '@angular/core';
import { CanActivateFn, Router, UrlTree } from '@angular/router';

import { AuthStore } from './auth.store';

export const userGuard: CanActivateFn = (_route, state) =>
  authorize(state.url, (authStore) => authStore.isUser());

export const adminGuard: CanActivateFn = (_route, state) =>
  authorize(state.url, (authStore) => authStore.isAdmin());

export const loginRedirectGuard: CanActivateFn = () => {
  const authStore = inject(AuthStore);
  const router = inject(Router);

  return authStore.isLoggedIn() ? router.createUrlTree(['/scan']) : true;
};

function authorize(
  returnUrl: string,
  hasAccess: (authStore: AuthStore) => boolean,
): true | UrlTree {
  const authStore = inject(AuthStore);
  const router = inject(Router);

  if (!authStore.isLoggedIn()) {
    return router.createUrlTree(['/login'], { queryParams: { returnUrl } });
  }

  return hasAccess(authStore)
    ? true
    : router.createUrlTree(['/forbidden'], { queryParams: { returnUrl } });
}

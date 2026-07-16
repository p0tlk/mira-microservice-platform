import { InjectionToken, inject } from '@angular/core';
import Keycloak from 'keycloak-js';

import { RUNTIME_CONFIG } from '../config/runtime-config';

export const KEYCLOAK_CLIENT = new InjectionToken<Keycloak>('KEYCLOAK_CLIENT', {
  providedIn: 'root',
  factory: () => {
    const config = inject(RUNTIME_CONFIG).keycloak;

    return new Keycloak({
      url: config.url,
      realm: config.realm,
      clientId: config.clientId,
    });
  },
});

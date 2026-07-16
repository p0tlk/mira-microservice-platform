import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';

import { AuthStore } from './auth.store';

@Component({
  selector: 'app-access-denied-page',
  imports: [MatButtonModule, MatCardModule, MatIconModule, RouterLink],
  templateUrl: './access-denied.page.html',
  styleUrl: './access-denied.page.scss',
})
export class AccessDeniedPage {
  private readonly authStore = inject(AuthStore);

  protected readonly signingOut = signal(false);

  protected signOut(): void {
    this.signingOut.set(true);
    void this.authStore.logout().finally(() => this.signingOut.set(false));
  }
}

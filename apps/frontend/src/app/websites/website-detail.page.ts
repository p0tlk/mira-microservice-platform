import { Component, effect, input, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatIconModule } from '@angular/material/icon';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { RouterLink } from '@angular/router';

import { reportStatusClass, reportStatusLabel } from '../reports/report-status';
import { WebsiteDetailStore } from './website-detail.store';

@Component({
  selector: 'app-website-detail-page',
  imports: [
    MatButtonModule,
    MatCardModule,
    MatChipsModule,
    MatIconModule,
    MatPaginatorModule,
    MatProgressBarModule,
    MatTableModule,
    RouterLink,
  ],
  providers: [WebsiteDetailStore],
  templateUrl: './website-detail.page.html',
  styleUrl: './website-detail.page.scss',
})
export class WebsiteDetailPage {
  readonly uuid = input.required<string>();

  protected readonly store = inject(WebsiteDetailStore);
  protected readonly columns = ['uuid', 'status', 'progress', 'created_at', 'actions'];
  protected readonly statusLabel = reportStatusLabel;
  protected readonly statusClass = reportStatusClass;

  constructor() {
    effect(() => {
      this.store.load(this.uuid());
    });
  }

  protected changePage(event: PageEvent): void {
    this.store.setReportsPage(event.pageIndex, event.pageSize);
  }

  protected length(): number {
    return this.store.totalPages() * this.store.pageSize();
  }
}

import { AfterViewInit, Component, ViewChild, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatPaginator, MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { RouterLink } from '@angular/router';

import { WebsiteListStore } from './website-list.store';

@Component({
  selector: 'app-website-list-page',
  imports: [MatButtonModule, MatCardModule, MatIconModule, MatPaginatorModule, MatProgressBarModule, MatTableModule, RouterLink],
  providers: [WebsiteListStore],
  templateUrl: './website-list.page.html',
  styleUrl: './website-list.page.scss',
})
export class WebsiteListPage implements AfterViewInit {
  @ViewChild(MatPaginator) private readonly paginator?: MatPaginator;

  protected readonly store = inject(WebsiteListStore);
  protected readonly columns = ['uuid', 'reportCount', 'actions'];

  ngAfterViewInit(): void {
    this.store.load();
  }

  protected changePage(event: PageEvent): void {
    this.store.setPage(event.pageIndex, event.pageSize);
  }

  protected length(): number {
    return this.store.totalPages() * this.store.pageSize();
  }
}

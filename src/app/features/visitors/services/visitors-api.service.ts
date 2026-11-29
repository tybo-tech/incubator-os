import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, catchError, map, shareReplay, throwError, timeout } from 'rxjs';
import { Constants } from '../../../../services/service';
import { RawVisitorNode, Visitor } from '../models/visitor.models';
import { normaliseVisitors } from '../utils/visitor.transform';

@Injectable({ providedIn: 'root' })
export class VisitorsApiService {
  private readonly http = inject(HttpClient);
  private cache$: Observable<Visitor[]> | null = null;

  /**
   * Fetch the live visitor list. The 3k-record payload is cached in memory so
   * switching tabs or filters never re-downloads it; `refresh` bypasses the
   * cache.
   */
  load(force = false): Observable<Visitor[]> {
    if (!force && this.cache$) return this.cache$;

    this.cache$ = this.http
      .get<RawVisitorNode[]>(Constants.VisitorsApiUrl, {
        params: { TableName: Constants.VisitorsTable },
        headers: { Accept: 'application/json' },
      })
      .pipe(
        timeout(60_000),
        map((payload) => {
          if (!Array.isArray(payload)) {
            throw new Error('The visitor API returned an unexpected response.');
          }
          return normaliseVisitors(payload);
        }),
        catchError((error) => {
          this.cache$ = null;
          return throwError(() => error);
        }),
        shareReplay({ bufferSize: 1, refCount: false }),
      );

    return this.cache$;
  }
}

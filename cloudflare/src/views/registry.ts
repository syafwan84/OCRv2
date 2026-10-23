/**
 * Every view, keyed by its path under views/ in the PHP app.
 */

import type { ViewFn } from '../lib/View';
import vadmin_audit from './admin/audit';
import vadmin_users from './admin/users';
import vauth_login from './auth/login';
import verrors_404 from './errors/404';
import vlayout from './layout';
import voverview from './overview';
import vpartials_no_patient from './partials/no_patient';
import vpartials_patient_picker from './partials/patient_picker';
import vpartials_sidebar from './partials/sidebar';
import vpartials_topbar from './partials/topbar';
import vpatients_form from './patients/form';
import vpatients_index from './patients/index';
import vphases_adjuvant from './phases/adjuvant';
import vphases_detection from './phases/detection';
import vphases_diagnosis from './phases/diagnosis';
import vphases_outcomes from './phases/outcomes';
import vphases_recurrence from './phases/recurrence';
import vphases_rehab from './phases/rehab';
import vphases_staging from './phases/staging';
import vphases_summary from './phases/summary';
import vphases_surgery from './phases/surgery';
import vphases_survivorship from './phases/survivorship';
import vphases_treatment from './phases/treatment';
import vquality from './quality';
import vresearch from './research';

export const views: Record<string, ViewFn> = {
  'admin/audit': vadmin_audit,
  'admin/users': vadmin_users,
  'auth/login': vauth_login,
  'errors/404': verrors_404,
  'layout': vlayout,
  'overview': voverview,
  'partials/no_patient': vpartials_no_patient,
  'partials/patient_picker': vpartials_patient_picker,
  'partials/sidebar': vpartials_sidebar,
  'partials/topbar': vpartials_topbar,
  'patients/form': vpatients_form,
  'patients/index': vpatients_index,
  'phases/adjuvant': vphases_adjuvant,
  'phases/detection': vphases_detection,
  'phases/diagnosis': vphases_diagnosis,
  'phases/outcomes': vphases_outcomes,
  'phases/recurrence': vphases_recurrence,
  'phases/rehab': vphases_rehab,
  'phases/staging': vphases_staging,
  'phases/summary': vphases_summary,
  'phases/surgery': vphases_surgery,
  'phases/survivorship': vphases_survivorship,
  'phases/treatment': vphases_treatment,
  'quality': vquality,
  'research': vresearch,
};


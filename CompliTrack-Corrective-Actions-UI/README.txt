Corrective Actions UI revision
Back up current files. Extract into C:\dev\CompliTrack. Rebuild with npm run build and php artisan view:clear.
Three files only; existing API/presenter unchanged. Reference is checkCode, not an invented CAR number. Corrective Action tab shows existing nextAction; root cause and official CAR Log fields are not exposed by the presenter. Verification retains first authorized transition behavior. Browser and database tests not run.

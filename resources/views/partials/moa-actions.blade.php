<div class="modal fade" id="moaActionsModal" tabindex="-1" aria-labelledby="moaActionsTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" id="moaActionsDialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="moaActionsTitle">MOA Actions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="moaActionsMenu">
                <p id="moaActionsCompany" class="fw-bold"></p>
                <div id="moaActionsContent"></div>
            </div>
        <form id="moaUnlinkForm" method="POST" hidden>
            @csrf
            <div class="modal-body">
                <div class="moa-unlink-heading">
                    <span class="moa-unlink-icon"><i class="fa fa-user-minus" aria-hidden="true"></i></span>
                    <div><span class="moa-unlink-eyebrow">Manage linked students</span><p id="moaUnlinkCompany" class="fw-bold"></p></div>
                </div>
                <p class="moa-unlink-description">Select the students to unlink. Their current school year is shown below. The MOA file, student accounts, and submitted documents will stay unchanged.</p>
                <div id="moaUnlinkEmpty" class="moa-unlink-empty" role="status" hidden>
                    <i class="fa fa-users" aria-hidden="true"></i>
                    <strong>No students are linked to this MOA</strong>
                    <p>There is nothing to unlink. A submission voucher may still exist even when no student accounts are linked. You can return to Actions to view or manage this MOA.</p>
                </div>
                <div id="moaUnlinkStudents"></div>
                <div id="moaUnlinkSelection">
                    <p id="moaUnlinkCount" aria-live="polite">0 students selected</p>
                    <label class="d-flex gap-2 align-items-start moa-unlink-confirm">
                        <input type="checkbox" name="confirm_unlink" value="1" required>
                        <span>I confirm that only the selected students should be unlinked from this MOA.</span>
                    </label>
                    <p id="moaUnlinkHint" aria-live="polite">Choose at least one student, then tick the confirmation box.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="moaUnlinkBack"><i class="fa fa-arrow-left" aria-hidden="true"></i> Back to Actions</button>
                <button type="submit" class="btn btn-danger" id="moaUnlinkSubmit" disabled>Unlink Selected Students</button>
            </div>
        </form>
        </div>
    </div>
</div>

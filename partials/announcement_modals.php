<!-- filepath: c:\xampp\htdocs\membership_system\partials\announcement_modals.php -->
<?php if (isAuthorized(['admin', 'officer'])): ?>
  <!-- Create Announcement Modal -->
  <div id="announce-modal" class="modal">
    <div class="modal-content">
      <button class="close-button" title="Close" aria-label="Close">&times;</button>
      <h3>Create Announcement</h3>
      <form id="announceForm" class="form-grid">
        <input type="hidden" name="created_by" value="<?= $_SESSION['user_id'] ?>">
        <div class="form-row">
          <label for="to">To: </label>
          <select id="to" name="to" required>
            <option value="">Select Target Audience</option>
            <option value="all">All members</option>
            <option value="officers">Officers</option>
            <option value="admins">Admins</option>
          </select>
        </div>
        <div class="form-row">
          <label for="title">Subject:</label>
          <input type="text" id="title" name="title" required>
        </div>
        <div class="form-row">
          <label for="content">Content:</label>
          <textarea name="content" id="content" rows="4" required></textarea>
        </div>
        <div class="form-row">
          <label for="send_email">
            <input type="checkbox" id="send_email" name="send_email" value="1">
            Send Email Notification
          </label>
        </div>
        <div class="form-footer">
          <button type="submit" class="submit-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-send"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
            Post
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<!-- View Modal (Accessible to All Roles) -->
<div id="view-modal" class="modal">
  <div class="modal-content">
    <button class="close-button" title="Close" aria-label="Close">&times;</button>
    <h3>View Announcement</h3>
    <div class="form-grid">
      <div class="form-row"><label>To:</label><span id="view-to"></span></div>
      <div class="form-row"><label>Subject:</label><span id="view-title"></span></div>
      <div class="form-row"><label>Content:</label><p id="view-content"></p></div>
      <div class="form-row"><label>Posted:</label><span id="view-date"></span></div>
    </div>
  </div>
</div>

<?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
  <!-- Edit Modal -->
  <div id="edit-modal" class="modal">
    <div class="modal-content">
      <button class="close-button" title="Close" aria-label="Close">&times;</button>
      <h3>Edit Announcement</h3>
      <form id="editForm" class="form-grid">
        <input type="hidden" id="edit-id" name="id">
        <div class="form-row">
          <label for="edit-to">To:</label>
          <select name="to" id="edit-to" required>
            <option value="">Select Target Audience</option>
            <option value="all">All members</option>
            <option value="officers">Officers</option>
            <option value="admins">Admins</option>
          </select>
        </div>
        <div class="form-row">
          <label for="edit-title">Subject:</label>
          <input type="text" id="edit-title" name="title" required>
        </div>
        <div class="form-row">
          <label for="edit-content">Content:</label>
          <textarea name="content" id="edit-content" rows="4" required></textarea>
        </div>
        <div class="form-footer">
          <button type="submit" class="submit-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            Update
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Delete Modal -->
  <div id="delete-modal" class="modal">
    <div class="modal-content">
      <button class="close-button" title="Close" aria-label="Close">&times;</button>
      <h3>Delete Announcement</h3>
      <div class="delete-confirmation">
        <div class="warning-icon">
          <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
            <line x1="12" y1="9" x2="12" y2="13"></line>
            <line x1="12" y1="17" x2="12.01" y2="17"></line>
          </svg>
        </div>
        <p class="warning-text">Are you sure you want to delete this announcement?</p>
        <div class="announcement-details">
          <p><strong>Title:</strong> <span id="delete-title"></span></p>
          <p><strong>Posted by:</strong> <span id="delete-author"></span></p>
          <p><strong>Date:</strong> <span id="delete-date"></span></p>
        </div>
        <form id="deleteForm" class="form-grid">
          <input type="hidden" id="delete-id" name="id">
          <div class="form-row">
            <label for="delete-reason">Reason for deletion (optional):</label>
            <textarea id="delete-reason" name="reason" rows="3" placeholder="Enter reason for deletion..."></textarea>
          </div>
          <div class="form-footer">
            <button type="button" class="btn cancel-btn" onclick="closeAllModals()">
              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
              </svg>
              Cancel
            </button>
            <button type="submit" class="btn delete-btn">
              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"></polyline>
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
              </svg>
              Delete
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Error Message Modal -->
<div id="error-modal" class="modal">
  <div class="modal-content error-content">
    <button class="close-button" title="Close" aria-label="Close">&times;</button>
    <h3>Error</h3>
    <p id="error-message"></p>
    <div class="form-footer">
      <button type="button" class="submit-btn" onclick="closeAllModals()">OK</button>
    </div>
  </div>
</div>

<style>
.delete-confirmation {
  text-align: center;
  padding: 20px;
}

.warning-icon {
  margin-bottom: 20px;
}

.warning-text {
  color: #dc2626;
  font-size: 1.2em;
  margin-bottom: 20px;
}

.announcement-details {
  background: #f8f9fa;
  padding: 15px;
  border-radius: 8px;
  margin: 20px 0;
  text-align: left;
}

.announcement-details p {
  margin: 10px 0;
}

.form-footer {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}

.btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 16px;
  border-radius: 6px;
  border: none;
  cursor: pointer;
  font-weight: 500;
  transition: all 0.2s;
}

.cancel-btn {
  background-color: #e5e7eb;
  color: #374151;
}

.cancel-btn:hover {
  background-color: #d1d5db;
}

.delete-btn {
  background-color: #fee2e2;
  color: #dc2626;
}

.delete-btn:hover {
  background-color: #fecaca;
}

#delete-reason {
  width: 100%;
  padding: 8px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  resize: vertical;
  font-family: inherit;
}

.btn svg {
  width: 20px;
  height: 20px;
}
</style>
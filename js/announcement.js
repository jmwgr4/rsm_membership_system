/**
 * Announcement Management System
 * Handles UI interactions and CRUD operations for announcements
 */

// DOM references
const announcementList = document.querySelector('.announcements-grid');
const announceForm = document.getElementById('announceForm');
const editForm = document.getElementById('editForm');
const deleteForm = document.getElementById('deleteForm');

/**
 * Loads all announcements from the server
 */
function loadAnnounce() {
  fetch('api/get_announcements.php')
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }
      return response.json();
    })
    .then(data => {
      if (data.success) {
        displayAnnouncements(data.announcements);
      } else {
        showError(data.message || 'Failed to load announcements', 'error', data);
      }
    })
    .catch(error => {
      console.error('Error loading announcements:', error);
      showError(
        'Failed to load announcements',
        'error',
        {
          message: error.message,
          timestamp: new Date().toISOString()
        }
      );
    });
}

/**
 * Displays announcements in the list container
 * @param {Array} announcements - List of announcement objects
 */
function displayAnnouncements(announcements) {
  if (!announcementList) {
    console.error('Announcement list container not found');
    return;
  }

  announcementList.innerHTML = '';
  
  if (!announcements || announcements.length === 0) {
    // Display empty state
    announcementList.innerHTML = `
      <div class="empty-state">
        <h3>No announcements found</h3>
        <p>There are no announcements at this time</p>
      </div>
    `;
    return;
  }
  
  // Create HTML for each announcement
  announcements.forEach(announcement => {
    const card = document.createElement('div');
    card.className = 'announcement-card';
      
    card.innerHTML = `
      <div class="announcement-header">
        <div>
          <h3>${escapeHTML(announcement.title)}</h3>
          <span>Posted by: ${escapeHTML(announcement.creator_name)}</span>
        </div>
        <span class="announcement-date">${announcement.formatted_date}</span>
      </div>
      <div class="announcement-details">
        <p>${escapeHTML(announcement.content)}</p>
      </div>
      <div class="announcement-actions">
        <button onclick="viewAnnouncement(${announcement.id})" class="action-btn view-btn">View</button>
        ${announcement.can_edit ? `
          <button onclick="editAnnouncement(${announcement.id})" class="action-btn edit-btn">Edit</button>
          <button onclick="deleteAnnouncement(${announcement.id}, '${escapeHTML(announcement.title)}', '${escapeHTML(announcement.creator_name)}', '${escapeHTML(announcement.formatted_date)}')" class="action-btn delete-btn">Delete</button>
        ` : ''}
      </div>
    `;
    
    announcementList.appendChild(card);
  });
}

/**
 * Views an announcement
 * @param {number} id - The announcement ID
 */
function viewAnnouncement(id) {
  fetch(`api/view_announcement.php?id=${id}`)
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }
      return response.json();
    })
    .then(data => {
      if (data.success) {
        const announcement = data.announcement;
        
        // Populate view modal
        document.getElementById('view-to').textContent = getAudienceLabel(announcement.target_audience);
        document.getElementById('view-title').textContent = announcement.title;
        document.getElementById('view-content').textContent = announcement.content;
        document.getElementById('view-date').textContent = announcement.formatted_created_at;
        
        // Show the modal
        openModal('view-modal');
      } else {
        showError(data.message || 'Failed to load announcement');
      }
    })
    .catch(error => {
      showError(`Error: ${error.message}`);
      console.error('Error viewing announcement:', error);
    });
}

/**
 * Opens the edit form for a specific announcement
 * @param {number} id - The announcement ID
 */
function editAnnouncement(id) {
  fetch(`api/edit_announcement.php?id=${id}`)
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }
      return response.json();
    })
    .then(data => {
      if (data.success) {
        const announcement = data.announcement;
        
        // Populate edit form
        document.getElementById('edit-id').value = announcement.id;
        document.getElementById('edit-to').value = announcement.target_audience;
        document.getElementById('edit-title').value = announcement.title;
        document.getElementById('edit-content').value = announcement.content;
        
        // Show the modal
        openModal('edit-modal');
      } else {
        showError(data.message || 'Failed to load announcement for editing');
      }
    })
    .catch(error => {
      showError(`Error: ${error.message}`);
      console.error('Error editing announcement:', error);
    });
}

/**
 * Deletes an announcement
 * @param {number} id - The announcement ID
 * @param {string} title - The announcement title
 * @param {string} author - The announcement author
 * @param {string} date - The announcement date
 */
function deleteAnnouncement(id, title, author, date) {
    const modal = document.getElementById('delete-modal');
    const deleteTitle = document.getElementById('delete-title');
    const deleteAuthor = document.getElementById('delete-author');
    const deleteDate = document.getElementById('delete-date');
    const deleteId = document.getElementById('delete-id');
    const deleteReason = document.getElementById('delete-reason');
    
    // Populate modal with announcement details
    deleteTitle.textContent = title;
    deleteAuthor.textContent = author;
    deleteDate.textContent = date;
    deleteId.value = id;
    deleteReason.value = ''; // Clear previous reason
    
    // Show modal
    modal.style.display = 'block';
    
    // Handle form submission
    const deleteForm = document.getElementById('deleteForm');
    deleteForm.onsubmit = async (e) => {
        e.preventDefault();
        
        try {
            const formData = new FormData(deleteForm);
            const response = await fetch('api/delete_announcement.php', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            if (!response.ok) {
                throw new Error(data.message || 'Failed to delete announcement');
            }
            
            if (data.success) {
                // Show success message
                showError('Announcement deleted successfully', 'success');
                // Close modal
                closeAllModals();
                // Reload announcements
                loadAnnounce();
            } else {
                throw new Error(data.message || 'Failed to delete announcement');
            }
        } catch (error) {
            console.error('Error:', error);
            // Show detailed error information
            showError(
                'Failed to delete announcement',
                'error',
                {
                    message: error.message,
                    announcement: {
                        id: id,
                        title: title,
                        author: author,
                        date: date
                    },
                    timestamp: new Date().toISOString()
                }
            );
        }
    };
}

/**
 * Shows an error message in the error modal
 * @param {string} message - The error message to display
 * @param {string} type - The type of message (error, success, warning)
 * @param {Object} details - Additional error details to display
 */
function showError(message, type = 'error', details = null) {
  const errorModal = document.getElementById('error-modal');
  const errorTitle = document.getElementById('error-title');
  const errorMessage = document.getElementById('error-message');
  const errorDetails = document.getElementById('error-details');
  
  if (errorModal && errorMessage) {
    // Set the message type
    errorModal.className = 'modal-content error-content ' + type;
    
    // Set the title based on type
    errorTitle.textContent = type.charAt(0).toUpperCase() + type.slice(1);
    
    // Set the main message
    errorMessage.textContent = message;
    
    // Handle additional details
    if (details) {
      errorDetails.style.display = 'block';
      if (typeof details === 'object') {
        errorDetails.textContent = JSON.stringify(details, null, 2);
      } else {
        errorDetails.textContent = details;
      }
    } else {
      errorDetails.style.display = 'none';
    }
    
    // Show the modal
    openModal('error-modal');
  } else {
    // Fallback to alert if modal elements are not found
    alert(message);
  }
}

/**
 * Opens a modal by ID
 * @param {string} modalId - The ID of the modal to open
 */
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.style.display = 'block';
    document.body.classList.add('modal-open');
  }
}

/**
 * Closes all modals
 */
function closeAllModals() {
  document.querySelectorAll('.modal').forEach(modal => {
    modal.style.display = 'none';
  });
  document.body.classList.remove('modal-open');
}

/**
 * Gets the display label for an audience type
 * @param {string} audience - The audience type
 * @returns {string} The display label
 */
function getAudienceLabel(audience) {
  switch(audience) {
    case 'all': return 'All members';
    case 'officers': return 'Officers';
    case 'admins': return 'Admins';
    default: return 'Unknown';
  }
}

/**
 * Escapes HTML special characters
 * @param {string} str - The string to escape
 * @returns {string} The escaped string
 */
function escapeHTML(str) {
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

// Initialize when the DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
  // Load announcements if the container exists
  if (announcementList) {
  loadAnnounce();
  }
  
  // Close modal when clicking on close buttons
  document.querySelectorAll('.close-button').forEach(btn => {
    btn.addEventListener('click', closeAllModals);
  });
  
  // Close modal when clicking outside the modal content
  document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) {
        closeAllModals();
      }
    });
  });
  
  // Handle escape key press to close modals
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeAllModals();
    }
  });
  
  // Create announcement form submission
  if (announceForm) {
  announceForm.addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    
    fetch('api/create_announcement.php', {
      method: 'POST',
      body: formData
    })
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }
      return response.json();
    })
    .then(data => {
      if (data.success) {
        closeAllModals();
          // Add the new announcement to the list
          const announcements = [data.announcement, ...announcementList.querySelectorAll('.announcement-card')];
          displayAnnouncements(announcements);
          // Clear form
          announceForm.reset();
      } else {
        showError(data.message || 'Failed to create announcement');
      }
    })
    .catch(error => {
      showError(`Error: ${error.message}`);
      console.error('Error creating announcement:', error);
    });
  });
  }
  
  // Edit announcement form submission
  if (editForm) {
  editForm.addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    
    fetch('api/update_announcement.php', {
      method: 'POST',
      body: formData
    })
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP error ${response.status}`);
      }
      return response.json();
    })
    .then(data => {
      if (data.success) {
        closeAllModals();
          loadAnnounce(); // Reload the announcements list
          // Clear form
          editForm.reset();
      } else {
        showError(data.message || 'Failed to update announcement');
      }
    })
    .catch(error => {
      showError(`Error: ${error.message}`);
      console.error('Error updating announcement:', error);
    });
  });
  }
});
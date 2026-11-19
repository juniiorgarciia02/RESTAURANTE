<style>
    .list-page .page-title {
        font-weight: 600;
        font-size: 1.6rem;
    }

    .list-page .card {
        border: none;
        border-radius: 0.6rem;
    }

    .stat-card {
        border-left: 4px solid transparent;
        transition: transform .15s ease, box-shadow .15s ease;
    }

    .stat-card:hover {
        transform: translateY(-2px);
    }

    .stat-card.border-left-success { border-left-color: #28a745; }
    .stat-card.border-left-danger  { border-left-color: #dc3545; }
    .stat-card.border-left-primary { border-left-color: #007bff; }
    .stat-card.border-left-warning { border-left-color: #ffc107; }
    .stat-card.border-left-info    { border-left-color: #17a2b8; }

    .stat-label {
        font-size: .78rem;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #8892a0;
        font-weight: 600;
        margin-bottom: .25rem;
    }

    .stat-value {
        font-size: 1.4rem;
        font-weight: 700;
        color: #2c3440;
    }

    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }

    .bg-success-soft { background-color: rgba(40, 167, 69, .12); }
    .bg-danger-soft  { background-color: rgba(220, 53, 69, .12); }
    .bg-primary-soft { background-color: rgba(0, 123, 255, .12); }
    .bg-warning-soft { background-color: rgba(255, 193, 7, .15); }
    .bg-info-soft    { background-color: rgba(23, 162, 184, .12); }

    .list-table thead th {
        border-top: none;
        border-bottom: 1px solid #edf0f3;
        font-size: .75rem;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #8892a0;
        font-weight: 600;
        white-space: nowrap;
    }

    .list-table td {
        vertical-align: middle;
    }

    .avatar-circle {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: #eef2ff;
        color: #4f5bd5;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: .85rem;
        flex-shrink: 0;
    }

    .search-input-group {
        position: relative;
    }

    .search-input-group i {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #b7c0cc;
    }

    .search-input-group input {
        padding-left: 2.25rem;
    }
</style>

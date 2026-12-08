import { Link, router, usePage } from '@inertiajs/react';
import { can, PERMISSIONS } from '../../../lib/permissions';
import { EyeOutlined } from '@ant-design/icons';
import { Alert, Input, Pagination, Table } from 'antd';
import React, { useEffect, useRef, useState } from 'react'
import { useT } from '../../../lib/i18n';

const SHAPES = { portrait: 'Portrait', landscape: 'Landscape', square: 'Square' };
const STATUSES = { draft: 'Draft', processing: 'Processing', pending_review: 'Pending review', changes_requested: 'Changes requested', approved: 'Approved', rejected: 'Rejected', archived: 'Archived' };

function ItemList({ adminItems, search, sortBy: initialSortBy, sortOrder: initialSortOrder }) {
  const { flash, auth } = usePage().props
  const { t, n, taka } = useT()
  const [searchTerm, setSearchTerm] = useState(search || "");
  const [sortBy, setSortBy] = useState(initialSortBy || 'id');
  const [sortOrder, setSortOrder] = useState(initialSortOrder || 'desc');
  const [currentPage, setCurrentPage] = useState(adminItems?.current_page || 1);
  const isFirstRender = useRef(true);

  useEffect(() => {
    // The server already rendered the first page; only reload on changes.
    if (isFirstRender.current) {
      isFirstRender.current = false;
      return;
    }
    const delayDebounce = setTimeout(() => {
      router.get("/admin/items", { search: searchTerm, sortBy, sortOrder, page: currentPage }, { preserveState: true, replace: true });
    }, 600);
    return () => clearTimeout(delayDebounce);
  }, [searchTerm, sortBy, sortOrder, currentPage]);

  const sortOrderFor = (field) =>
    sortBy === field ? (sortOrder === 'asc' ? 'ascend' : 'descend') : null;

  const columns = [
    { title: t('No.'), dataIndex: "id", sorter: true, sortOrder: sortOrderFor("id") },
    { title: t('Title'), dataIndex: "title", sorter: true, sortOrder: sortOrderFor("title") },
    { title: t('Artist'), dataIndex: "artist_name" },
    { title: t('Category'), dataIndex: "category_name" },
    { title: t('Price'), dataIndex: "price", render: (value) => taka(value), sorter: true, sortOrder: sortOrderFor("price") },
    { title: t('Stock'), dataIndex: "stock", render: (value) => value == null ? '—' : n(value) },
    {
      title: t('Size'),
      key: "size",
      render: (_, row) => (row.width && row.height ? `${n(Number(row.width))} × ${n(Number(row.height))} ${t(row.unit)}` : "—"),
    },
    { title: t('Shape'), dataIndex: "orientation", render: (value) => SHAPES[value] ? t(SHAPES[value]) : value },
    { title: t('Status'), dataIndex: "status", render: (value) => STATUSES[value] ? t(STATUSES[value]) : value },
    {
      title: t('Action'),
      dataIndex: "id",
      key: "action",
      render: (id) => (
        <Link href={`/items/${id}`}>
          <EyeOutlined />
        </Link>
      )
    },
  ]

  const onTableChange = (pagination, filter, sorter) => {
    const { order, field } = sorter;
    if (!order) {
      // Sorting cleared: back to default.
      setSortBy('id');
      setSortOrder('desc');
    } else {
      setSortBy(field);
      setSortOrder(order === 'ascend' ? 'asc' : 'desc');
    }
    setCurrentPage(1);
  };

  return (
    <div>
      {flash?.success && <Alert type="success" message={flash.success} showIcon className='mb-2' />}
      <div className='my-2 flex flex-wrap items-center justify-between gap-3 py-2'>
        <div>
          {can(auth?.user, PERMISSIONS.MANAGE_CATALOG) && (
            <Link href='/admin/item/create' className='inline-flex h-9 items-center rounded bg-sage-600 px-4 text-sm font-medium text-white hover:bg-sage-700'>
              + {t('Add artwork')}
            </Link>
          )}
        </div>
        <div className='w-full sm:w-64'>
          <Input
            type='text'
            value={searchTerm}
            onChange={(e) => {
              setSearchTerm(e.target.value);
              setCurrentPage(1);
            }}
            placeholder={t('Search artworks…')}
          />
        </div>
      </div>
      <div>
        <Table
          columns={columns}
          rowKey="id"
          dataSource={adminItems?.data}
          pagination={false}
          onChange={onTableChange}
          scroll={{ x: 'max-content' }}
        />
      </div>
      <div className='flex justify-center sm:justify-end sm:px-4'>
        <Pagination
          current={adminItems?.current_page}
          total={adminItems?.total}
          pageSize={adminItems?.per_page}
          onChange={setCurrentPage}
          showSizeChanger={false}
          showLessItems
          style={{ marginTop: 20, textAlign: "center" }}
        />
      </div>
    </div>
  )
}

export default ItemList

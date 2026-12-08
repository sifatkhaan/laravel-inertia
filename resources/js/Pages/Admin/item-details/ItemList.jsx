import { Link, router, usePage } from '@inertiajs/react';
import { can, PERMISSIONS } from '../../../lib/permissions';
import { EyeOutlined } from '@ant-design/icons';
import { Alert, Input, Pagination, Table } from 'antd';
import React, { useEffect, useRef, useState } from 'react'

function ItemList({ adminItems, search, sortBy: initialSortBy, sortOrder: initialSortOrder }) {
  const { flash, auth } = usePage().props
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
    { title: "SL", dataIndex: "id", sorter: true, sortOrder: sortOrderFor("id") },
    { title: "Title", dataIndex: "title", sorter: true, sortOrder: sortOrderFor("title") },
    { title: "Artist", dataIndex: "artist_name" },
    { title: "Category", dataIndex: "category_name" },
    { title: "Price", dataIndex: "price", sorter: true, sortOrder: sortOrderFor("price") },
    { title: "Stock", dataIndex: "stock" },
    {
      title: "Size",
      key: "size",
      render: (_, row) => (row.width && row.height ? `${Number(row.width)} × ${Number(row.height)} ${row.unit}` : "—"),
    },
    { title: "Mode", dataIndex: "orientation" },
    { title: "Status", dataIndex: "status" },
    {
      title: "Action",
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
      <div className='flex justify-between items-center my-2 py-2'>
        <div>
          {can(auth?.user, PERMISSIONS.MANAGE_CATALOG) && (
            <Link href='/admin/item/create' className='bg-slate-500 rounded-sm shadow-md text-center text-white p-1 px-2'>
              + Add New
            </Link>
          )}
        </div>
        <div>
          <Input
            type='text'
            value={searchTerm}
            onChange={(e) => {
              setSearchTerm(e.target.value);
              setCurrentPage(1);
            }}
            placeholder="Search items..."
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
        />
      </div>
      <div className='flex justify-end px-4'>
        <Pagination
          current={adminItems?.current_page}
          total={adminItems?.total}
          pageSize={adminItems?.per_page}
          onChange={setCurrentPage}
          showSizeChanger={false}
          style={{ marginTop: 20, textAlign: "center" }}
        />
      </div>
    </div>
  )
}

export default ItemList

import { Link, useForm } from '@inertiajs/react'
import { Alert, Button, Col, Input, Progress, Radio, Row, Select, Upload } from 'antd'
import axios from 'axios';
import { UploadOutlined } from "@ant-design/icons";
import React, { useState } from 'react'
const { TextArea } = Input;

function AddItem({ categories, dimensions, authors, materials, media }) {
  const [uploadProgress, setUploadProgress] = useState(0);
  const [uploading, setUploading] = useState(false);
  const [uploadError, setUploadError] = useState(null);
  const [fileList, setFileList] = useState([]);
  const [videoList, setVideoList] = useState([]);
  const { data, setData, post, errors, processing } = useForm({
    name: '',
    image: null,
    price: 0,
    description: '',
    category_id: null,
    is_portrait: 0,
    video: null,
    subcategory_id: null,
    media_id: null,
    material_id: null,
    dimension_id: null,
    author_id: null,
  })

  const filterSubCategories = data.category_id ? categories.find((cat) => cat.id == data.category_id)?.subcategories || [] : []

  const handleChange = ({ fileList }) => {
    const latestFile = fileList.slice(-1)[0];
    setFileList(fileList.slice(-1));
    setData('image', latestFile?.originFileObj || null);
  };

  // The image is sent with the form; just mark the antd upload as done.
  const customRequest = ({ onSuccess }) => onSuccess("ok");

  // Upload the video right away and keep only its stored path in the form.
  const handleVideoUpload = async ({ file, fileList }) => {
    if (file.status === 'removed') {
      setVideoList([]);
      setData('video', null);
      return;
    }
    const rawFile = file.originFileObj || file;
    setVideoList(fileList.slice(-1));

    const formData = new FormData();
    formData.append("video", rawFile);

    try {
      setUploading(true);
      setUploadError(null);
      setUploadProgress(0);

      const res = await axios.post("/admin/item/upload-video", formData, {
        onUploadProgress: (progressEvent) => {
          if (progressEvent.total) {
            setUploadProgress(Math.round((progressEvent.loaded * 100) / progressEvent.total));
          }
        }
      });

      setData("video", res.data.path);
    } catch (error) {
      setData("video", null);
      setVideoList([]);
      setUploadError(error.response?.data?.message || 'Video upload failed');
    } finally {
      setUploading(false);
    }
  };

  function onSubmit(e) {
    e.preventDefault()
    if (uploading) return;
    // useForm sends multipart/form-data automatically because `image` is a File.
    post("/admin/item/store", { forceFormData: true });
  }

  const errorList = Object.values(errors);

  return (
    <div>
      {errorList.length > 0 && (
        <Alert
          type="error"
          className='mb-4'
          message={<ul className='list-disc pl-4'>{errorList.map((msg) => <li key={msg}>{msg}</li>)}</ul>}
        />
      )}
      {uploadError && <Alert type="error" className='mb-4' message={uploadError} />}
      <form onSubmit={onSubmit} className='block'>
        <Row gutter={{ xs: 8, sm: 16, md: 24, lg: 32 }} className='mb-4'>
          <Col
            span={6}
          >
            <Input
              type="text"
              // className='border border-gray-700'
              value={data.name}
              onChange={(e) => setData('name', e.target.value)}
              placeholder='Enter Name'
            />
          </Col>
          <Col span={6}>
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.category_id}
              options={categories?.map((category) => {
                return {
                  value: category.id,
                  label: category.name
                }
              })}
              onChange={(value) => setData((prev) => ({ ...prev, category_id: value, subcategory_id: null }))}
              placeholder='Select Category'
            />
          </Col>
          <Col span={6}>
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.subcategory_id}
              options={filterSubCategories?.map((subcategory) => {
                return {
                  value: subcategory.id,
                  label: subcategory.name
                }
              })}
              onChange={(value) => setData('subcategory_id', value)}
              placeholder='Select sub Category'
            />
          </Col>
          <Col span={6}>
            <Input
              type="text"
              // className='border border-gray-700'
              value={data.price}
              onChange={(e) => setData('price', e.target.value)}
              placeholder='Enter Price'
            />
          </Col>
        </Row>
        <Row gutter={{ xs: 8, sm: 16, md: 24, lg: 32 }} className='mb-4'>
          <Col
            span={6}
          >
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.dimension_id}
              options={dimensions?.map((dimension) => {
                return {
                  value: dimension.id,
                  label: dimension.height
                }
              })}
              onChange={(value) => setData('dimension_id', value)}
              placeholder='Select dimension'
            />
          </Col>
          <Col span={6}>
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.author_id}
              options={authors?.map((athour) => {
                return {
                  value: athour.id,
                  label: athour.name
                }
              })}
              onChange={(value) => setData('author_id', value)}
              placeholder='Select Author'
            />
          </Col>
          <Col span={6}>
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.media_id}
              options={media?.map((media) => {
                return {
                  value: media.id,
                  label: media.name
                }
              })}
              onChange={(value) => setData('media_id', value)}
              placeholder='Select Media'
            />
          </Col>
          <Col span={6}>
            <Select
              showSearch
              type="text"
              className='w-full'
              value={data.material_id}
              options={materials?.map((material) => {
                return {
                  value: material.id,
                  label: material.name
                }
              })}
              onChange={(value) => setData('material_id', value)}
              placeholder='Select Material'
            />
          </Col>
        </Row>
        <Row gutter={{ xs: 8, sm: 16, md: 24, lg: 32 }} >
          <Col span={6}>
            <Upload
              className='flex'
              listType="picture-card"
              fileList={fileList}
              onChange={handleChange}
              customRequest={customRequest}
              showUploadList={{ showPreviewIcon: false }}
            >
              <Button>+</Button>
            </Upload>
          </Col>
          <Col span={6}>
            <TextArea
              className='border border-gray-700'
              rows={3}
              value={data.description}
              onChange={(e) => setData('description', e.target.value)}
              placeholder='Enter Description'
            />
          </Col>
          <Col span={6}>
            <Radio.Group
              onChange={(e) => setData('is_portrait', e.target.value)}
              value={data.is_portrait}
            >
              <Radio value={0}>Landscape</Radio>
              <Radio value={1}>Portrait</Radio>
            </Radio.Group>
          </Col>
          <Col span={6}>
            <Upload
              // listType="picture-card"
              beforeUpload={() => false} // upload is handled in handleVideoUpload
              fileList={videoList}
              onChange={handleVideoUpload}
              maxCount={1}
              accept="video/*"
            >
              <Button icon={<UploadOutlined />}>
              {uploading ? "Uploading..." : "Upload Video"}
              </Button>
            </Upload>
            {uploading && (
                <Progress percent={uploadProgress} status={uploadProgress === 100 ? "success" : "active"} />
            )}
          </Col>
        </Row>
        <Row gutter={{ xs: 8, sm: 16, md: 24, lg: 32 }} className='my-4'>
          <Col span={24} className='flex justify-end gap-2'>
            <Link href='/admin/items'>
              <button type="button" className="bg-red-500 px-6 py-2 text-white rounded-md">Close</button>
            </Link>
            <button type="submit" className="bg-green-500 px-6 py-2 text-white rounded-md" disabled={processing || uploading}>Save</button>
          </Col>
        </Row>
      </form>
    </div>
  )
}

export default AddItem